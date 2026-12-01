</main>

<footer class="rodape">
    <div class="container rodape-conteudo">
        <div>
            <p class="rodape-marca"><i class="bi bi-sun-fill" aria-hidden="true"></i> Fiscaliza Araraquara</p>
            <p class="mb-0">Canal para os moradores avisarem a prefeitura sobre problemas na cidade.</p>
        </div>
        <ul class="rodape-links">
            <li><a href="/fiscaliza/index.php#como-funciona">Como funciona</a></li>
            <li><a href="/fiscaliza/denuncias/index.php">Problemas da cidade</a></li>
        </ul>
        <p class="rodape-credito">Projeto de Extensão – ADS – Fatec Araraquara, <?= date('Y') ?></p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(endereco_asset('js/acessibilidade.js')) ?>"></script>
<script>
// Formulários com data-confirmar pedem confirmação antes de enviar (ex.: excluir).
document.querySelectorAll('form[data-confirmar]').forEach(function (form) {
    form.addEventListener('submit', function (evento) {
        if (!confirm(form.dataset.confirmar)) {
            evento.preventDefault();
        }
    });
});
</script>
</body>
</html>
