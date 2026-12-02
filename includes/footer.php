</main>
<footer class="pie">
    <?= gota_svg() ?> Gota Cero · Sistema de Monitoreo y Reducción del Consumo de Agua Escolar · CBTIS 166 · <?= date('Y') ?>
</footer>
<?php if (usuario()): ?>
</div><!-- /.principal -->
<?php endif; ?>
<script>
// Confirmación antes de acciones irreversibles (botones con data-confirmar)
document.querySelectorAll('[data-confirmar]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
        if (!confirm(el.dataset.confirmar)) ev.preventDefault();
    });
});
</script>
</body>
</html>
