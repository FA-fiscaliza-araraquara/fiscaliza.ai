<?php
// Moderação feita por agentes e administradores: aprovar ou rejeitar denúncias
// pendentes, mudar status e prioridade das publicadas e comentar no histórico.
// Cada ação roda numa transação que trava a linha da denúncia (FOR UPDATE),
// confere se o status ainda é o que a página mostrou e grava o histórico junto.

require_once __DIR__ . '/fotos.php';

/** Ordem de atendimento: da mais grave para a mais leve. */
const PRIORIDADES = ['urgente', 'alta', 'media', 'baixa'];

/** Expressão de ordenação por prioridade (urgente primeiro), para a fila. */
const SQL_ORDEM_PRIORIDADE = "FIELD(d.prioridade, 'urgente', 'alta', 'media', 'baixa')";

/** Mudanças de status permitidas: [status atual => [para onde pode ir]]. */
const TRANSICOES = [
    'pendente'     => ['aberta', 'rejeitada'],
    'aberta'       => ['em_andamento', 'resolvida'],
    'em_andamento' => ['resolvida', 'aberta'],
    'resolvida'    => ['em_andamento'],
    'rejeitada'    => [],
];

const MSG_CONFLITO = 'Esta denúncia foi alterada por outra pessoa enquanto você a avaliava. Confira e tente de novo.';
const MSG_PROPRIA = 'Você não pode avaliar uma denúncia que você mesmo enviou.';
const MSG_TRANSICAO = 'Esta mudança de status não é permitida.';
const MSG_CONTEUDO_MUDOU = 'O autor alterou esta denúncia enquanto você a avaliava. Confira o conteúdo atualizado e aprove de novo.';

function transicao_permitida(string $de, string $para): bool
{
    return in_array($para, TRANSICOES[$de] ?? [], true);
}

/** Agente ou admin, desde que não seja o autor da denúncia. */
function pode_moderar(array $denuncia, ?array $usuario): bool
{
    return eh_equipe($usuario) && !eh_autor($denuncia, $usuario);
}

/** Comentário entre 5 e 1000 caracteres (mantém as quebras de linha). */
function comentario_valido(string $comentario): bool
{
    $tamanho = mb_strlen(limpar_texto_longo($comentario));
    return $tamanho >= 5 && $tamanho <= 1000;
}

function registrar_historico(mysqli $conn, int $denuncia_id, int $usuario_id, ?string $de, string $para,
                             ?string $comentario): void
{
    $stmt = mysqli_prepare($conn, 'INSERT INTO historico (denuncia_id, usuario_id, status_anterior, status_novo, comentario)
        VALUES (?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'iisss', $denuncia_id, $usuario_id, $de, $para, $comentario);
    mysqli_stmt_execute($stmt);
}

/**
 * "Versão" do conteúdo que o agente está vendo: texto da denúncia + fotos.
 * O formulário de aprovação envia a versão da página; se o autor editou algo
 * no meio tempo, as versões não batem e a aprovação é recusada.
 */
function versao_denuncia(mysqli $conn, int $id): string
{
    $stmt = mysqli_prepare($conn, 'SELECT titulo, descricao, endereco, ponto_referencia, categoria_id, bairro_id
        FROM denuncias WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $texto = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    $fotos = array_map(fn($f) => [$f['id'], $f['arquivo'], $f['legenda']], fotos_da_denuncia($conn, $id));
    return hash('sha256', json_encode([$texto, $fotos]));
}

/**
 * Roda uma ação de moderação: abre a transação, trava a denúncia, confere o
 * autor e o status esperado e chama $gravar($denuncia). Se $gravar devolver
 * uma mensagem, desfaz tudo e a repassa. Retorna null quando deu certo, ou a
 * mensagem de erro (e nada é gravado).
 */
function moderar(mysqli $conn, int $id, int $agente_id, string $status_esperado, callable $gravar): ?string
{
    mysqli_begin_transaction($conn);
    try {
        $stmt = mysqli_prepare($conn, 'SELECT id, autor_id, status, prioridade, agente_id
            FROM denuncias WHERE id = ? FOR UPDATE');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $denuncia = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        $erro = null;
        if ($denuncia === null || $denuncia['status'] !== $status_esperado) {
            $erro = MSG_CONFLITO;
        } elseif ((int) $denuncia['autor_id'] === $agente_id) {
            $erro = MSG_PROPRIA;
        }
        if ($erro !== null) {
            mysqli_rollback($conn);
            return $erro;
        }
        $erro = $gravar($denuncia);
        if (is_string($erro)) {
            mysqli_rollback($conn);
            return $erro;
        }
        mysqli_commit($conn);
        return null;
    } catch (Throwable $erro) {
        mysqli_rollback($conn);
        throw $erro;
    }
}

/**
 * pendente → aberta: publica, define a prioridade e o agente responsável.
 * $versao é a versão do conteúdo que o agente viu (null só nos testes antigos).
 */
function aprovar_denuncia(mysqli $conn, int $id, int $agente_id, string $prioridade, string $comentario,
                          ?string $versao = null): ?string
{
    if (!in_array($prioridade, PRIORIDADES, true)) {
        return 'Escolha uma prioridade.';
    }
    $comentario = limpar_texto_longo($comentario);
    if (mb_strlen($comentario) > 1000) {
        return 'Escreva um comentário (5 a 1000 caracteres).';
    }
    return moderar($conn, $id, $agente_id, 'pendente',
        function () use ($conn, $id, $agente_id, $prioridade, $comentario, $versao): ?string {
        // A linha está travada: as fotos do autor também não mudam agora.
        if ($versao !== null && !hash_equals(versao_denuncia($conn, $id), $versao)) {
            return MSG_CONTEUDO_MUDOU;
        }
        $stmt = mysqli_prepare($conn, "UPDATE denuncias SET status = 'aberta', prioridade = ?, agente_id = ?,
            publicado_em = NOW() WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'sii', $prioridade, $agente_id, $id);
        mysqli_stmt_execute($stmt);
        registrar_historico($conn, $id, $agente_id, 'pendente', 'aberta',
            $comentario !== '' ? $comentario : 'Denúncia aprovada e publicada.');
        return null;
    });
}

/** pendente → rejeitada, com o motivo (que o cidadão vê). */
function rejeitar_denuncia(mysqli $conn, int $id, int $agente_id, string $motivo): ?string
{
    $motivo = limpar_texto($motivo);
    $tamanho = mb_strlen($motivo);
    if ($tamanho < 5 || $tamanho > 255) {
        return 'Informe o motivo da rejeição (5 a 255 caracteres).';
    }
    return moderar($conn, $id, $agente_id, 'pendente', function () use ($conn, $id, $agente_id, $motivo): void {
        $stmt = mysqli_prepare($conn, "UPDATE denuncias SET status = 'rejeitada', motivo_rejeicao = ?, agente_id = ?
            WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'sii', $motivo, $agente_id, $id);
        mysqli_stmt_execute($stmt);
        registrar_historico($conn, $id, $agente_id, 'pendente', 'rejeitada', $motivo);
    });
}

/** Muda o status de uma denúncia publicada (aberta, em andamento, resolvida). */
function mudar_status(mysqli $conn, int $id, int $agente_id, string $de, string $para, string $comentario): ?string
{
    // Pendentes só saem por aprovar/rejeitar (que exigem prioridade ou motivo).
    if ($de === 'pendente' || !transicao_permitida($de, $para)) {
        return MSG_TRANSICAO;
    }
    if (!comentario_valido($comentario)) {
        return 'Explique a mudança no comentário (5 a 1000 caracteres).';
    }
    $comentario = limpar_texto_longo($comentario);
    return moderar($conn, $id, $agente_id, $de, function () use ($conn, $id, $agente_id, $de, $para, $comentario): void {
        // resolvido_em: preenchido ao resolver, limpo ao reabrir.
        $stmt = mysqli_prepare($conn, "UPDATE denuncias SET status = ?,
            agente_id = COALESCE(agente_id, ?),
            resolvido_em = IF(? = 'resolvida', NOW(), NULL)
            WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'sisi', $para, $agente_id, $para, $id);
        mysqli_stmt_execute($stmt);
        registrar_historico($conn, $id, $agente_id, $de, $para, $comentario);
    });
}

/** Muda a prioridade de uma denúncia publicada e registra no histórico. */
function mudar_prioridade(mysqli $conn, int $id, int $agente_id, string $de_status, string $prioridade): ?string
{
    if (!in_array($prioridade, PRIORIDADES, true)) {
        return 'Escolha uma prioridade.';
    }
    if (!in_array($de_status, STATUS_PUBLICOS, true)) {
        return MSG_TRANSICAO;
    }
    return moderar($conn, $id, $agente_id, $de_status,
        function (array $denuncia) use ($conn, $id, $agente_id, $de_status, $prioridade): void {
            if ($denuncia['prioridade'] === $prioridade) {
                return; // nada mudou: não polui o histórico
            }
            $stmt = mysqli_prepare($conn, 'UPDATE denuncias SET prioridade = ?, agente_id = COALESCE(agente_id, ?)
                WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $prioridade, $agente_id, $id);
            mysqli_stmt_execute($stmt);
            registrar_historico($conn, $id, $agente_id, $de_status, $de_status, 'Prioridade alterada de '
                . rotulo_prioridade($denuncia['prioridade']) . ' para ' . rotulo_prioridade($prioridade) . '.');
        });
}

/** Comentário no histórico sem mudar o status (só em denúncias publicadas). */
function comentar_denuncia(mysqli $conn, int $id, int $agente_id, string $de_status, string $comentario): ?string
{
    if (!comentario_valido($comentario)) {
        return 'Escreva um comentário (5 a 1000 caracteres).';
    }
    if (!in_array($de_status, STATUS_PUBLICOS, true)) {
        return MSG_TRANSICAO;
    }
    $comentario = limpar_texto_longo($comentario);
    return moderar($conn, $id, $agente_id, $de_status, function () use ($conn, $id, $agente_id, $de_status, $comentario): void {
        registrar_historico($conn, $id, $agente_id, $de_status, $de_status, $comentario);
    });
}

// ---------------------------------------------------------------------------
// Fila de moderação
// ---------------------------------------------------------------------------

/** Status das abas da fila, na ordem em que aparecem. */
const STATUS_FILA = ['pendente', 'aberta', 'em_andamento', 'resolvida', 'rejeitada'];

/** WHERE da fila: um status e filtros opcionais (busca, categoria, bairro, prioridade). */
function filtro_fila(string $status, array $filtros): array
{
    $status = in_array($status, STATUS_FILA, true) ? $status : 'pendente';
    $sql = 'd.status = ?';
    $tipos = 's';
    $valores = [$status];
    if (($filtros['busca'] ?? '') !== '') {
        $termo = termo_like($filtros['busca']);
        $sql .= ' AND (d.titulo LIKE ? OR d.descricao LIKE ?)';
        $tipos .= 'ss';
        array_push($valores, $termo, $termo);
    }
    foreach (['categoria_id', 'bairro_id'] as $campo) {
        if ((int) ($filtros[$campo] ?? 0) > 0) {
            $sql .= " AND d.$campo = ?";
            $tipos .= 'i';
            $valores[] = (int) $filtros[$campo];
        }
    }
    if (in_array($filtros['prioridade'] ?? null, PRIORIDADES, true)) {
        $sql .= ' AND d.prioridade = ?';
        $tipos .= 's';
        $valores[] = $filtros['prioridade'];
    }
    return [$sql, $tipos, $valores];
}

function listar_fila(mysqli $conn, string $status, array $filtros, array $ordem, array $paginacao): array
{
    [$where, $tipos, $valores] = filtro_fila($status, $filtros);
    $sql = "SELECT d.id, d.titulo, d.status, d.prioridade, d.criado_em, d.publicado_em, d.autor_id,
            c.nome AS categoria, b.nome AS bairro, a.nome AS autor_nome, g.nome AS agente_nome,
            (SELECT COUNT(*) FROM fotos f WHERE f.denuncia_id = d.id) AS total_fotos
        FROM denuncias d
        JOIN categorias c ON c.id = d.categoria_id
        JOIN bairros b ON b.id = d.bairro_id
        JOIN usuarios a ON a.id = d.autor_id
        LEFT JOIN usuarios g ON g.id = d.agente_id
        WHERE $where
        ORDER BY {$ordem['sql']}, d.criado_em ASC, d.id ASC
        LIMIT ? OFFSET ?";
    array_push($valores, $paginacao['limite'], $paginacao['offset']);
    return mysqli_fetch_all(consultar($conn, $sql, $tipos . 'ii', $valores), MYSQLI_ASSOC);
}

function contar_fila(mysqli $conn, string $status, array $filtros): int
{
    [$where, $tipos, $valores] = filtro_fila($status, $filtros);
    return (int) mysqli_fetch_row(consultar($conn, "SELECT COUNT(*) FROM denuncias d WHERE $where", $tipos, $valores))[0];
}

/** Quantas denúncias há em cada status (para as abas). */
function resumo_fila(mysqli $conn): array
{
    $resumo = array_fill_keys(STATUS_FILA, 0);
    $resultado = mysqli_query($conn, 'SELECT status, COUNT(*) AS qtd FROM denuncias GROUP BY status');
    while ($linha = mysqli_fetch_assoc($resultado)) {
        $resumo[$linha['status']] = (int) $linha['qtd'];
    }
    return $resumo;
}
