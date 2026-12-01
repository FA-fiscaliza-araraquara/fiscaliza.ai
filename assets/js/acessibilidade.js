// Botões de acessibilidade da faixa do topo: aumentar e diminuir a letra e
// ligar o alto contraste. A escolha fica guardada no navegador (localStorage)
// e vale para todas as páginas. O cabeçalho já aplica a escolha antes de
// desenhar a página; aqui só tratamos os cliques.
(function () {
    var raiz = document.documentElement;
    var MIN = -1, MAX = 3; // 100% até 150% (o padrão é 112,5% = 18 px)

    function ler(chave, padrao) {
        try { return localStorage.getItem(chave) || padrao; } catch (erro) { return padrao; }
    }

    function guardar(chave, valor) {
        try { localStorage.setItem(chave, valor); } catch (erro) { /* sem localStorage: vale só nesta página */ }
    }

    function aplicarLetra(nivel) {
        raiz.style.fontSize = nivel ? (112.5 + 12.5 * nivel) + '%' : '';
        guardar('fz-letra', String(nivel));
    }

    function atualizarBotaoContraste() {
        var botao = document.querySelector('[data-acessibilidade="contraste"]');
        if (botao) {
            botao.setAttribute('aria-pressed', raiz.classList.contains('alto-contraste') ? 'true' : 'false');
        }
    }

    document.querySelectorAll('[data-acessibilidade]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var nivel = parseInt(ler('fz-letra', '0'), 10) || 0;
            switch (botao.dataset.acessibilidade) {
                case 'aumentar':
                    aplicarLetra(Math.min(MAX, nivel + 1));
                    break;
                case 'diminuir':
                    aplicarLetra(Math.max(MIN, nivel - 1));
                    break;
                case 'contraste':
                    raiz.classList.toggle('alto-contraste');
                    guardar('fz-contraste', raiz.classList.contains('alto-contraste') ? '1' : '0');
                    atualizarBotaoContraste();
                    break;
            }
        });
    });

    atualizarBotaoContraste();

    // Botão "Mostrar" dos campos de senha: troca entre esconder (••••) e mostrar o texto.
    document.querySelectorAll('[data-mostrar-senha]').forEach(function (botao) {
        var campo = document.getElementById(botao.dataset.mostrarSenha);
        if (!campo) {
            return;
        }
        botao.addEventListener('click', function () {
            var mostrar = campo.type === 'password';
            campo.type = mostrar ? 'text' : 'password';
            botao.querySelector('span').textContent = mostrar ? 'Esconder' : 'Mostrar';
            botao.querySelector('i').className = mostrar ? 'bi bi-eye-slash' : 'bi bi-eye';
            botao.setAttribute('aria-label', mostrar ? 'Esconder senha' : 'Mostrar senha');
            campo.focus();
        });
    });
})();
