<?php
/**
 * Outputs an inline <script> that syncs the server-saved theme to localStorage
 * before theme-toggle.js runs — so the correct theme is applied on every page load.
 * Include this in <head> on all sales pages.
 */
if (!isset($pdo) || !isset($_SESSION['user_id'])) return;

try {
    $_themeStmt = $pdo->prepare("SELECT theme FROM user_settings WHERE user_id = ? LIMIT 1");
    $_themeStmt->execute([$_SESSION['user_id']]);
    $_themeRow = $_themeStmt->fetch();
    $_serverTheme = (isset($_themeRow['theme']) && $_themeRow['theme'] === 'dark') ? 'dark' : 'light';
} catch (Exception $_e) {
    $_serverTheme = 'light';
}
?>
<script>
// Sync server-saved theme to localStorage before theme-toggle.js
(function(){
    var t = '<?php echo $_serverTheme; ?>';
    localStorage.setItem('theme', t);
    if (t === 'dark') document.documentElement.setAttribute('data-theme','dark');
    else document.documentElement.removeAttribute('data-theme');
})();
</script>
<?php
