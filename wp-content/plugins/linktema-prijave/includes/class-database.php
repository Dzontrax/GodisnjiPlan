<?php
defined('ABSPATH') || exit;

final class LinkTema_Prijave_Database {
    const VERSION = '0.3.30';

    public static function registrations_table() {
        global $wpdb;
        return $wpdb->prefix . 'linktema_prijave';
    }

    public static function calculations_table() {
        global $wpdb;
        return $wpdb->prefix . 'linktema_calculations';
    }

    public static function upgrade() {
        global $wpdb;
        $registrations = self::registrations_table();
        $calculations = self::calculations_table();
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta("CREATE TABLE {$registrations} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT, post_id bigint(20) unsigned NOT NULL,
            first_name varchar(100) NOT NULL, last_name varchar(100) NOT NULL,
            email varchar(190) NOT NULL DEFAULT '', phone varchar(50) NOT NULL DEFAULT '',
            height varchar(20) NOT NULL DEFAULT '', weight varchar(20) NOT NULL DEFAULT '',
            participant_note text NULL,
            transport varchar(30) NOT NULL, paid decimal(10,2) NOT NULL DEFAULT 0.00,
            deposit_sent_at datetime NULL,
            risk_statement_sent_at datetime NULL,
            risk_statement_token_hash char(64) NOT NULL DEFAULT '',
            risk_statement_accepted_at datetime NULL,
            risk_is_minor tinyint(1) NOT NULL DEFAULT 0,
            risk_identifier_type varchar(20) NOT NULL DEFAULT '',
            risk_identifier_value varchar(100) NOT NULL DEFAULT '',
            risk_ice_contact varchar(190) NOT NULL DEFAULT '',
            risk_signer_name varchar(190) NOT NULL DEFAULT '',
            risk_document_version varchar(20) NOT NULL DEFAULT '',
            risk_document_hash char(64) NOT NULL DEFAULT '',
            calculation_id bigint(20) unsigned NOT NULL DEFAULT 0, created_at datetime NOT NULL,
            created_by bigint(20) unsigned NOT NULL DEFAULT 0, PRIMARY KEY (id), KEY post_id (post_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$calculations} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT, post_id bigint(20) unsigned NOT NULL,
            title varchar(190) NOT NULL, action_date date NULL, end_date date NULL,
            exchange_rate decimal(10,2) NOT NULL DEFAULT 118.00,
            own_transport_price decimal(10,2) NOT NULL DEFAULT 0.00,
            transport_surcharge decimal(10,2) NOT NULL DEFAULT 0.00,
            transport_surcharge_is_manual tinyint(1) NOT NULL DEFAULT 0,
            transport_type varchar(16) NOT NULL DEFAULT 'van',
            van_rental_cost decimal(10,2) NOT NULL DEFAULT 0.00,
            flight_ticket_cost decimal(10,2) NOT NULL DEFAULT 0.00,
            flight_extra_cost decimal(10,2) NOT NULL DEFAULT 0.00,
            estimated_distance decimal(10,2) NOT NULL DEFAULT 0.00,
            fuel_price decimal(10,2) DEFAULT NULL,
            toll_cost decimal(10,2) NOT NULL DEFAULT 0.00,
            deposit_amount decimal(10,2) NOT NULL DEFAULT 0.00,
            trip_info_subject varchar(255) NOT NULL DEFAULT '',
            trip_info_body longtext NULL,
            cancellation_email_subject varchar(255) NOT NULL DEFAULT '',
            cancellation_email_body longtext NULL,
            is_cancelled tinyint(1) NOT NULL DEFAULT 0,
            cancellation_reason text NULL,
            created_at datetime NOT NULL, created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (id), KEY post_id (post_id)
        ) {$charset};");
        self::add_column($calculations, 'end_date', 'date NULL AFTER action_date');
        self::add_column($calculations, 'own_transport_price', 'decimal(10,2) NOT NULL DEFAULT 0.00 AFTER exchange_rate');
        self::add_column($calculations, 'transport_surcharge', 'decimal(10,2) NOT NULL DEFAULT 0.00 AFTER own_transport_price');
        self::add_column($calculations, 'transport_surcharge_is_manual', 'tinyint(1) NOT NULL DEFAULT 0 AFTER transport_surcharge');
        self::add_column($calculations, 'transport_type', "varchar(16) NOT NULL DEFAULT 'van'");
        self::add_column($calculations, 'van_rental_cost', 'decimal(10,2) NOT NULL DEFAULT 0.00');
        self::add_column($calculations, 'flight_ticket_cost', 'decimal(10,2) NOT NULL DEFAULT 0.00');
        self::add_column($calculations, 'flight_extra_cost', 'decimal(10,2) NOT NULL DEFAULT 0.00');
        self::add_column($calculations, 'estimated_distance', 'decimal(10,2) NOT NULL DEFAULT 0.00 AFTER transport_surcharge');
        self::add_column($calculations, 'fuel_price', 'decimal(10,2) DEFAULT NULL AFTER estimated_distance');
        self::add_column($calculations, 'toll_cost', 'decimal(10,2) NOT NULL DEFAULT 0.00 AFTER estimated_distance');
        self::add_column($calculations, 'deposit_amount', 'decimal(10,2) NOT NULL DEFAULT 0.00 AFTER own_transport_price');
        self::add_column($calculations, 'trip_info_subject', "varchar(255) NOT NULL DEFAULT '' AFTER deposit_amount");
        self::add_column($calculations, 'trip_info_body', 'longtext NULL AFTER trip_info_subject');
        self::add_column($calculations, 'cancellation_email_subject', "varchar(255) NOT NULL DEFAULT '' AFTER trip_info_body");
        self::add_column($calculations, 'cancellation_email_body', 'longtext NULL AFTER cancellation_email_subject');
        self::add_column($calculations, 'is_cancelled', 'tinyint(1) NOT NULL DEFAULT 0 AFTER deposit_amount');
        self::add_column($calculations, 'cancellation_reason', 'text NULL AFTER is_cancelled');
        self::add_column($registrations, 'height', "varchar(20) NOT NULL DEFAULT '' AFTER phone");
        self::add_column($registrations, 'participant_note', 'text NULL');
        self::add_column($registrations, 'weight', "varchar(20) NOT NULL DEFAULT '' AFTER height");
        self::add_column($registrations, 'deposit_sent_at', 'datetime NULL AFTER paid');
        self::add_column($registrations, 'risk_statement_sent_at', 'datetime NULL AFTER deposit_sent_at');
        self::add_column($registrations, 'risk_statement_token_hash', "char(64) NOT NULL DEFAULT '' AFTER risk_statement_sent_at");
        self::add_column($registrations, 'risk_statement_accepted_at', 'datetime NULL AFTER risk_statement_token_hash');
        self::add_column($registrations, 'risk_is_minor', 'tinyint(1) NOT NULL DEFAULT 0 AFTER risk_statement_accepted_at');
        self::add_column($registrations, 'risk_identifier_type', "varchar(20) NOT NULL DEFAULT '' AFTER risk_is_minor");
        self::add_column($registrations, 'risk_identifier_value', "varchar(100) NOT NULL DEFAULT '' AFTER risk_identifier_type");
        self::add_column($registrations, 'risk_ice_contact', "varchar(190) NOT NULL DEFAULT '' AFTER risk_identifier_value");
        self::add_column($registrations, 'risk_signer_name', "varchar(190) NOT NULL DEFAULT '' AFTER risk_ice_contact");
        self::add_column($registrations, 'risk_document_version', "varchar(20) NOT NULL DEFAULT '' AFTER risk_signer_name");
        self::add_column($registrations, 'risk_document_hash', "char(64) NOT NULL DEFAULT '' AFTER risk_document_version");
        self::migrate_legacy_rows();
        // Snapshot the old shared price once. New calculations start without a price.
        $settings = get_option('linktema_prijave_email_settings', []);
        if (isset($settings['fuel_price'])) {
            $price = max(0, (float) $settings['fuel_price']);
            if ($wpdb->update($calculations, ['fuel_price' => $price], ['fuel_price' => null], ['%f']) === false) return;
            unset($settings['fuel_price']);
            update_option('linktema_prijave_email_settings', $settings);
        }
        update_option('linktema_prijave_version', self::VERSION);
    }

    private static function add_column($table, $column, $definition) {
        global $wpdb;
        if (!$wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE '{$column}'")) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
        }
    }

    private static function migrate_legacy_rows() {
        global $wpdb;
        $registrations = self::registrations_table();
        $calculations = self::calculations_table();
        foreach ($wpdb->get_col("SELECT DISTINCT post_id FROM {$registrations} WHERE calculation_id = 0") as $post_id) {
            $wpdb->insert($calculations, [
                'post_id' => (int) $post_id,
                'title' => get_the_title($post_id) . ' — postojeća realizacija',
                'created_at' => current_time('mysql'),
                'created_by' => get_current_user_id(),
            ], ['%d', '%s', '%s', '%d']);
            if ($wpdb->insert_id) {
                $wpdb->update($registrations, ['calculation_id' => $wpdb->insert_id], ['post_id' => $post_id, 'calculation_id' => 0], ['%d'], ['%d', '%d']);
            }
        }
    }
}
