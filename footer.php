</main>
<?php if (empty($ocultarFooter)): ?>
<footer class="site-footer">
    <div class="container footer-grid">
        <div>
            <div class="footer-brand">TuTienda</div>
            <p style="margin:0;color:#94A3B8;">Indumentaria online &middot; Hecho en Argentina</p>
            <p style="margin:8px 0 0;color:#64748B;font-size:.8rem;">Entorno académico con pasarela de pago simulada (sin cobros reales).</p>
        </div>
        <div class="footer-col">
            <h4>Ayuda</h4>
            <a href="<?= BASE_URL ?>/cuenta/pedidos.php">Mis pedidos</a>
            <a href="<?= BASE_URL ?>/cuenta/reclamos.php">Reclamos</a>
            <a href="<?= BASE_URL ?>/contacto.php">Contacto</a>
        </div>
        <div class="footer-col">
            <h4>Legal</h4>
            <a href="<?= BASE_URL ?>/legal.php#terminos">Términos y condiciones</a>
            <a href="<?= BASE_URL ?>/legal.php#privacidad">Política de privacidad</a>
        </div>
    </div>
</footer>
<?php endif; ?>
</body>
</html>
