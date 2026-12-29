<?php
/**
 * Plugin Name: EST Prijave
 * Description: Evidencija učesnika, kalkulacije i obaveštenja za akcije.
 * Version: 0.3.29
 * Author: Extreme Summit Team
 * Text Domain: linktema-prijave
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/class-database.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-plan-pdf.php';

register_activation_hook(__FILE__, ['LinkTema_Prijave_Database', 'upgrade']);

add_action('plugins_loaded', function () {
    if (get_option('linktema_prijave_version') !== LinkTema_Prijave_Database::VERSION) {
        LinkTema_Prijave_Database::upgrade();
    }
});

new LinkTema_Prijave_Admin(__FILE__);
new LinkTema_Plan_PDF();
