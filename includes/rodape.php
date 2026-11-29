</main>

<footer class="rodape">
    <div class="container d-flex flex-column flex-md-row justify-content-between gap-2">
        <div>
            <span class="placa-rua placa-rua-pequena">Fiscaliza.ai</span>
            <span class="ms-2">Araraquara-SP</span>
        </div>
        <div class="text-md-end">
            Projeto de Extensão – ADS – Fatec Araraquara, <?= date('Y') ?>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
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
