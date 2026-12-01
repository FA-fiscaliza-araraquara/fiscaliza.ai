// Animação do topo da página inicial: o carrinho laranja percorre a rua e
// para em cada ponto famoso de Araraquara, mostrando o nome do lugar.
// Respeita "reduzir movimento" do sistema (o carrinho fica parado na Matriz)
// e tem um botão para pausar, como pedem as regras de acessibilidade.
(function () {
    var carrinho = document.getElementById('carrinho');
    var botao = document.getElementById('carrinho-pausar');
    if (!carrinho || !botao) {
        return;
    }
    var marcador = document.getElementById('carrinho-marcador');
    var caixa = document.getElementById('carrinho-caixa');
    var texto = document.getElementById('carrinho-texto');
    var ponta = document.getElementById('carrinho-ponta');

    var PARADAS = [
        { x: 470, nome: 'Laranjais' },
        { x: 618, nome: 'Arena da Fonte Luminosa' },
        { x: 806, nome: 'Igreja Matriz' },
        { x: 972, nome: 'Estação Ferroviária' }
    ];
    var VELOCIDADE = 90;   // pixels do desenho por segundo
    var ESPERA = 1800;     // milissegundos parado em cada ponto
    var INICIO = -90, FIM = 1320;

    var x = INICIO, parada = 0, esperando = 0, pausado = false, ultimo = null;

    function posicionar() {
        carrinho.setAttribute('transform', 'translate(' + Math.round(x) + ',252)');
    }

    function mostrar(ponto) {
        var largura = ponto.nome.length * 9.6 + 32;
        caixa.setAttribute('width', largura);
        texto.setAttribute('x', largura / 2);
        texto.textContent = ponto.nome;
        ponta.setAttribute('points', (largura / 2 - 8) + ',34 ' + (largura / 2 + 8) + ',34 ' + (largura / 2) + ',44');
        marcador.setAttribute('transform', 'translate(' + (ponto.x + 39 - largura / 2) + ',196)');
        marcador.setAttribute('opacity', '1');
    }

    function passo(agora) {
        if (ultimo === null) { ultimo = agora; }
        var dt = Math.min(64, agora - ultimo);
        ultimo = agora;
        if (!pausado) {
            if (esperando > 0) {
                esperando -= dt;
                if (esperando <= 0) { marcador.setAttribute('opacity', '0'); parada++; }
            } else {
                x += VELOCIDADE * dt / 1000;
                if (parada < PARADAS.length && x >= PARADAS[parada].x) {
                    x = PARADAS[parada].x;
                    esperando = ESPERA;
                    mostrar(PARADAS[parada]);
                }
                if (x > FIM) { x = INICIO; parada = 0; }
            }
            posicionar();
        }
        window.requestAnimationFrame(passo);
    }

    // Quem pediu ao sistema para reduzir animações vê o carrinho parado na Matriz.
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        x = PARADAS[2].x;
        posicionar();
        mostrar(PARADAS[2]);
        return;
    }

    botao.hidden = false;
    botao.addEventListener('click', function () {
        pausado = !pausado;
        botao.innerHTML = pausado
            ? '<i class="bi bi-play-fill" aria-hidden="true"></i> Continuar animação'
            : '<i class="bi bi-pause-fill" aria-hidden="true"></i> Pausar animação';
    });
    x = INICIO;
    posicionar();
    window.requestAnimationFrame(passo);
})();
