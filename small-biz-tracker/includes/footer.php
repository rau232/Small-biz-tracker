    </main>
    <footer class="app-footer">
      <?= APP_NAME ?> &middot; Technology for Social Good prototype &middot; All data shown is <strong>sample data</strong> for demonstration.
    </footer>
  </div>
</div>
<script src="<?= BASE_URL ?>/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script>
// Confirmation dialog for any element with data-confirm (forms: onsubmit; links: onclick)
document.addEventListener('submit', function (e) {
  var m = e.target.getAttribute('data-confirm');
  if (m && !confirm(m)) e.preventDefault();
});
document.addEventListener('click', function (e) {
  var a = e.target.closest('a[data-confirm]');
  if (a && !confirm(a.getAttribute('data-confirm'))) e.preventDefault();
});
</script>
<?php if (!empty($extraScripts)) echo $extraScripts; ?>
</body>
</html>
