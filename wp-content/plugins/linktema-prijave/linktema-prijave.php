<?php
/**
 * Plugin Name: LinkTema Registrations
 * Description: Internal participant registration records for each activity.
 * Version: 0.3.19
 * Author: LinkTema
 * Text Domain: linktema-prijave
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/class-database.php';
require_once __DIR__ . '/includes/class-admin.php';

register_activation_hook(__FILE__, ['LinkTema_Prijave_Database', 'upgrade']);

add_action('plugins_loaded', function () {
    if (get_option('linktema_prijave_version') !== LinkTema_Prijave_Database::VERSION) {
        LinkTema_Prijave_Database::upgrade();
    }
});

new LinkTema_Prijave_Admin(__FILE__);
