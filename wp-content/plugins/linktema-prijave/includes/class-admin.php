<?php
defined('ABSPATH') || exit;

final class LinkTema_Prijave_Admin {
    private const DEFAULT_SURCHARGE_PASSENGERS = 6;
    private const MAX_VAN_PASSENGERS = 8;
    private const TRANSPORT_TYPES = [
        'van' => 'Sopstveni kombi',
        'rental' => 'Rentirani kombi',
        'flight' => 'Avionski prevoz',
    ];

    private $plugin_file;

    public function __construct($plugin_file) {
        $this->plugin_file = $plugin_file;
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_post_linktema_save_calculation', [$this, 'save_calculation']);
        add_action('admin_post_linktema_delete_calculation', [$this, 'delete_calculation']);
        add_action('admin_post_linktema_bulk_delete_calculations', [$this, 'bulk_delete_calculations']);
        add_action('admin_post_linktema_delete_registration', [$this, 'delete_registration']);
        add_action('admin_post_linktema_send_deposit', [$this, 'send_deposit']);
        add_action('admin_post_linktema_send_risk_statement', [$this, 'send_risk_statement']);
        add_action('admin_post_linktema_reset_risk_statement', [$this, 'reset_risk_statement']);
        add_action('admin_post_linktema_view_risk_statement', [$this, 'view_risk_statement_pdf']);
        add_action('admin_post_linktema_download_risk_statement', [$this, 'download_risk_statement_pdf']);
        add_action('admin_post_linktema_send_trip_info', [$this, 'send_trip_info']);
        add_action('admin_post_linktema_send_cancellation_email', [$this, 'send_cancellation_email']);
        add_action('admin_post_linktema_save_action_report', [$this, 'save_action_report']);
        add_action('admin_post_linktema_export_calculation', [$this, 'export_calculation']);
        add_action('admin_post_linktema_export_all_emails', [$this, 'export_all_emails']);
        add_action('admin_post_linktema_export_year_emails', [$this, 'export_year_emails']);
        add_action('admin_post_linktema_save_email_settings', [$this, 'save_email_settings']);
        add_action('admin_post_linktema_send_test_email', [$this, 'send_test_email']);
        add_action('linktema_prijave_cleanup_risk_data', [$this, 'cleanup_expired_risk_data']);
        add_action('template_redirect', [$this, 'render_risk_statement_form'], 1);
        add_action('save_post_post', [$this, 'ensure_calculation_for_post'], 30, 2);
        add_action('before_delete_post', [$this, 'delete_calculation_for_post']);

        if (!wp_next_scheduled('linktema_prijave_cleanup_risk_data')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'linktema_prijave_cleanup_risk_data');
        }
    }

    public function register_menu() {
        add_menu_page('Kalkulacije', 'Kalkulacije', 'edit_posts', 'linktema-calculations', [$this, 'render_page'], 'dashicons-clipboard', 25);
        add_submenu_page('linktema-calculations', 'Podešavanja prijava', 'Podešavanja', 'edit_posts', 'linktema-prijave-settings', [$this, 'render_settings_page']);
    }

    public function cleanup_expired_risk_data() {
        global $wpdb;
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $cutoff = wp_date('Y-m-d', current_time('timestamp') - (10 * DAY_IN_SECONDS));
        $calculation_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$calculations} WHERE COALESCE(end_date, action_date) IS NOT NULL AND COALESCE(end_date, action_date) <= %s",
            $cutoff
        ));
        if (!$calculation_ids) return;

        foreach (array_map('absint', $calculation_ids) as $calculation_id) {
            $wpdb->update($registrations, [
                'risk_statement_sent_at' => null,
                'risk_statement_token_hash' => '',
                'risk_statement_accepted_at' => null,
                'risk_is_minor' => 0,
                'risk_identifier_type' => '',
                'risk_identifier_value' => '',
                'risk_ice_contact' => '',
                'risk_signer_name' => '',
                'risk_document_version' => '',
                'risk_document_hash' => '',
            ], ['calculation_id' => $calculation_id], ['%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s'], ['%d']);
        }
    }

    public function enqueue_assets($hook) {
        if (!in_array($hook, ['toplevel_page_linktema-calculations', 'kalkulacije_page_linktema-prijave-settings'], true)) return;
        $url = plugin_dir_url($this->plugin_file);
        wp_enqueue_style('linktema-prijave-admin', $url . 'assets/admin.css', [], filemtime(dirname(__DIR__) . '/assets/admin.css'));
        wp_enqueue_script('linktema-prijave-admin', $url . 'assets/admin.js', [], filemtime(dirname(__DIR__) . '/assets/admin.js'), true);
    }

    public function render_settings_page() {
        if (!current_user_can('edit_posts')) wp_die('Nemate dozvolu za pristup ovoj stranici.');
        $settings = $this->email_settings();
        $notice = sanitize_key($_GET['linktema_notice'] ?? '');
        $settings_tab = sanitize_key($_GET['linktema_settings_tab'] ?? '') === 'transport' ? 'transport' : 'email';
        require dirname(__DIR__) . '/templates/settings.php';
    }
//
    public function save_email_settings() {
        if (!current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_save_email_settings');
        $input = wp_unslash($_POST['linktema_email_settings'] ?? []);
        $settings_tab = sanitize_key($_POST['linktema_settings_tab'] ?? '') === 'transport' ? 'transport' : 'email';
        $settings = [
            'notification_email' => sanitize_email($input['notification_email'] ?? ''),
            'plan_pdf_email' => sanitize_email($input['plan_pdf_email'] ?? ''),
            'recipient_name' => sanitize_text_field($input['recipient_name'] ?? ''),
            'account_number' => sanitize_text_field($input['account_number'] ?? ''),
            'exchange_rate' => $this->money_value($input['exchange_rate'] ?? '') ?: 118,
            'deposit_amount' => $this->money_value($input['deposit_amount'] ?? ''),
            'payment_code' => preg_replace('/\D/', '', (string) ($input['payment_code'] ?? '289')),
            'sender_name' => sanitize_text_field($input['sender_name'] ?? 'Prijava sa sajta'),
            'confirmation_text' => sanitize_textarea_field($input['confirmation_text'] ?? ''),
            'contact_phone' => sanitize_text_field($input['contact_phone'] ?? ''),
            'van_passenger_seats' => min(self::MAX_VAN_PASSENGERS, max(1, (int) ($input['van_passenger_seats'] ?? 7))),
            'van_surcharge_passengers' => $this->surcharge_passengers($input['van_surcharge_passengers'] ?? null),
            'van_consumption' => $this->money_value($input['van_consumption'] ?? ''),
            'van_cost_per_km' => $this->money_value($input['van_cost_per_km'] ?? ''),
        ];
        update_option('linktema_prijave_email_settings', $settings);
        wp_safe_redirect(add_query_arg([
            'page' => 'linktema-prijave-settings',
            'linktema_notice' => 'saved',
            'linktema_settings_tab' => $settings_tab,
        ], admin_url('admin.php')));
        exit;
    }

    public function send_test_email() {
        if (!current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_send_test_email');
        $settings = $this->email_settings();
        $to = $settings['notification_email'];
        if (!$to) {
            wp_safe_redirect(admin_url('admin.php?page=linktema-prijave-settings&linktema_notice=missing-email'));
            exit;
        }
        $host = wp_parse_url(home_url(), PHP_URL_HOST);
        $from = 'noreply@' . preg_replace('/^www\./', '', (string) $host);
        $headers = ['From: ' . $settings['sender_name'] . ' <' . $from . '>'];
        $sent = wp_mail($to, 'Test mejl — EST prijave', "Ovo je probni mejl iz sistema EST prijava.\n\nAko ga vidiš, WordPress je uspešno predao mejl serveru.", $headers);
        wp_safe_redirect(admin_url('admin.php?page=linktema-prijave-settings&linktema_notice=' . ($sent ? 'test-sent' : 'test-failed')));
        exit;
    }

    public function ensure_calculation_for_post($post_id, $post) {
        if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || in_array($post->post_status, ['auto-draft', 'trash'], true)) return;
        if (get_post_meta($post_id, '_linktema_calculation_deleted', true)) return;
        global $wpdb;
        $table = LinkTema_Prijave_Database::calculations_table();
        $existing_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE post_id = %d LIMIT 1", $post_id));
        if ($existing_id) {
            $wpdb->update($table, [
                'title' => $post->post_title ?: 'Nova akcija',
                'action_date' => $this->action_date_for_post($post_id),
                'end_date' => $this->action_end_date_for_post($post_id),
            ], ['id' => $existing_id], ['%s', '%s', '%s'], ['%d']);
            return;
        }
        $wpdb->insert($table, [
            'post_id' => $post_id,
            'title' => $post->post_title ?: 'Nova akcija',
            'action_date' => $this->action_date_for_post($post_id),
            'end_date' => $this->action_end_date_for_post($post_id),
            'created_at' => current_time('mysql'),
            'created_by' => get_current_user_id(),
        ], ['%d', '%s', '%s', '%s', '%s', '%d']);
    }

    public function delete_calculation_for_post($post_id) {
        if (get_post_type($post_id) !== 'post') return;
        global $wpdb;
        $wpdb->delete(LinkTema_Prijave_Database::registrations_table(), ['post_id' => $post_id], ['%d']);
        $wpdb->delete(LinkTema_Prijave_Database::calculations_table(), ['post_id' => $post_id], ['%d']);
    }

    private function sync_calculations_with_posts() {
        global $wpdb;
        $table = LinkTema_Prijave_Database::calculations_table();
        $posts = get_posts([
            'post_type' => 'post',
            'post_status' => ['publish', 'future', 'draft', 'pending', 'private', 'archived'],
            'posts_per_page' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
        ]);

        foreach ($posts as $post) {
            if (get_post_meta($post->ID, '_linktema_calculation_deleted', true)) continue;
            $calculation_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE post_id = %d LIMIT 1", $post->ID));
            if (!$calculation_id) {
                $wpdb->insert($table, [
                    'post_id' => $post->ID,
                    'title' => $post->post_title ?: 'Nova akcija',
                    'action_date' => $this->action_date_for_post($post->ID),
                    'end_date' => $this->action_end_date_for_post($post->ID),
                    'created_at' => current_time('mysql'),
                    'created_by' => get_current_user_id(),
                ], ['%d', '%s', '%s', '%s', '%s', '%d']);
            } else {
                $wpdb->update($table, [
                    'title' => $post->post_title ?: 'Nova akcija',
                    'action_date' => $this->action_date_for_post($post->ID),
                    'end_date' => $this->action_end_date_for_post($post->ID),
                ], ['id' => $calculation_id], ['%s', '%s', '%s'], ['%d']);
            }
        }
    }

    private function action_date_for_post($post_id) {
        $exact_date = $this->date_field_value($post_id, 'action_date');
        if ($exact_date) return $exact_date;
        $values = [];
        if (function_exists('get_field')) $values[] = get_field('hero_date', $post_id, false);
        $values[] = get_post_meta($post_id, 'hero_date', true);

        $months = [
            'januar' => 1, 'januara' => 1, 'jan' => 1, 'jan.' => 1,
            'februar' => 2, 'februara' => 2, 'feb' => 2, 'feb.' => 2,
            'mart' => 3, 'marta' => 3, 'mar' => 3, 'mar.' => 3,
            'april' => 4, 'aprila' => 4, 'apr' => 4, 'apr.' => 4,
            'maj' => 5, 'maja' => 5,
            'jun' => 6, 'juna' => 6,
            'jul' => 7, 'jula' => 7,
            'avgust' => 8, 'avgusta' => 8, 'avg' => 8, 'avg.' => 8,
            'septembar' => 9, 'septembra' => 9, 'sep' => 9, 'sep.' => 9,
            'oktobar' => 10, 'oktobra' => 10, 'okt' => 10, 'okt.' => 10,
            'novembar' => 11, 'novembra' => 11, 'nov' => 11, 'nov.' => 11,
            'decembar' => 12, 'decembra' => 12, 'dec' => 12, 'dec.' => 12,
            'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4,
            'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8,
            'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
        ];

        foreach ($values as $value) {
            if (!is_scalar($value)) continue;
            $value = trim((string) $value);
            if ($value === '') continue;
            if (ctype_digit($value) && strlen($value) === 10) {
                $timestamp = (int) $value;
                if ($timestamp > 0) return wp_date('Y-m-d', $timestamp);
            }
            if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $matches)) {
                if (checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) return $matches[1] . '-' . $matches[2] . '-' . $matches[3];
            }
            if (preg_match('/(?:^|\D)(\d{4})[.\/-](\d{1,2})[.\/-](\d{1,2})(?:\D|$)/', $value, $matches)) {
                if (checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) return sprintf('%04d-%02d-%02d', $matches[1], $matches[2], $matches[3]);
            }
            if (preg_match('/(?:^|\D)(\d{1,2})(?:\s*[-–—]\s*\d{1,2})?[.\/-](\d{1,2})[.\/-](\d{4})(?:\D|$)/', $value, $matches)) {
                if (checkdate((int) $matches[2], (int) $matches[1], (int) $matches[3])) return sprintf('%04d-%02d-%02d', $matches[3], $matches[2], $matches[1]);
            }
            if (preg_match('/(\d{1,2})\.?(?:\s*[-–—]\s*\d{1,2}\.)?\s+([[:alpha:]čćžšđ.]+)\s+(\d{4})\.?/iu', $value, $matches)) {
                $month_name = function_exists('mb_strtolower') ? mb_strtolower($matches[2], 'UTF-8') : strtolower($matches[2]);
                $month = $months[$month_name] ?? 0;
                if ($month && checkdate($month, (int) $matches[1], (int) $matches[3])) return sprintf('%04d-%02d-%02d', $matches[3], $month, $matches[1]);
            }
            if (preg_match('/([[:alpha:]čćžšđ.]+)\s+(\d{1,2})(?:st|nd|rd|th)?[,]?\s+(\d{4})/iu', $value, $matches)) {
                $month_name = function_exists('mb_strtolower') ? mb_strtolower($matches[1], 'UTF-8') : strtolower($matches[1]);
                $month = $months[$month_name] ?? 0;
                if ($month && checkdate($month, (int) $matches[2], (int) $matches[3])) return sprintf('%04d-%02d-%02d', $matches[3], $month, $matches[2]);
            }
            if (preg_match('/(?:^|\D)(\d{1,2})(?:\s*[-–—]\s*\d{1,2})?[.\/-](\d{1,2})(?:\.|$)/', $value, $matches)) {
                $year = (int) current_time('Y');
                if ($year && checkdate((int) $matches[2], (int) $matches[1], $year)) return sprintf('%04d-%02d-%02d', $year, $matches[2], $matches[1]);
            }
            if (preg_match('/(\d{1,2})\.?(?:\s*[-–—]\s*\d{1,2}\.)?\s+([[:alpha:]čćžšđ.]+)(?:\.|$)/iu', $value, $matches)) {
                $month_name = function_exists('mb_strtolower') ? mb_strtolower($matches[2], 'UTF-8') : strtolower($matches[2]);
                $month = $months[$month_name] ?? 0;
                $year = (int) current_time('Y');
                if ($month && $year && checkdate($month, (int) $matches[1], $year)) return sprintf('%04d-%02d-%02d', $year, $month, $matches[1]);
            }
        }

        return null;
    }

    private function action_end_date_for_post($post_id) {
        return $this->date_field_value($post_id, 'action_end_date');
    }

    private function date_field_value($post_id, $field_name) {
        $values = [];
        if (function_exists('get_field')) $values[] = get_field($field_name, $post_id, false);
        $values[] = get_post_meta($post_id, $field_name, true);
        foreach ($values as $value) {
            if (!is_scalar($value)) continue;
            $value = trim((string) $value);
            if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $matches) && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
                return $matches[1] . '-' . $matches[2] . '-' . $matches[3];
            }
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
                return $value;
            }
        }
        return null;
    }

    private function report_date_range($post_id, $fallback) {
        $start = $this->action_date_for_post($post_id);
        $end = $this->action_end_date_for_post($post_id);
        if (!$start) return $fallback;
        $start_label = wp_date('d.m.Y', strtotime($start));
        if (!$end || $end === $start) return $start_label;
        return $start_label . ' – ' . wp_date('d.m.Y', strtotime($end));
    }

    public function render_page() {
        if (!current_user_can('edit_posts')) wp_die('Nemate dozvolu za pristup ovoj stranici.');
        $calculation_id = absint($_GET['calculation_id'] ?? 0);
        if ($calculation_id) {
            $this->render_detail($calculation_id);
            return;
        }
        $this->sync_calculations_with_posts();
        global $wpdb;
        $table = LinkTema_Prijave_Database::calculations_table();
        $search = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));
        $list_notice = sanitize_key($_GET['linktema_notice'] ?? '');
        $active_tab = sanitize_key($_GET['linktema_tab'] ?? '') === 'past' ? 'past' : 'current';
        $years = array_map('intval', $wpdb->get_col("SELECT DISTINCT YEAR(action_date) FROM {$table} WHERE action_date IS NOT NULL ORDER BY action_date DESC"));
        $selected_year = absint($_GET['linktema_year'] ?? 0);
        if ($selected_year && !in_array($selected_year, $years, true)) $selected_year = 0;
        $query = "SELECT calculations.* FROM {$table} AS calculations INNER JOIN {$wpdb->posts} AS posts ON posts.ID = calculations.post_id WHERE posts.post_status NOT IN ('trash', 'auto-draft')";
        $active_query = $query . " AND posts.post_status <> 'archived'";
        $archive_query = $query . " AND posts.post_status = 'archived'";
        // Post Types Order čuva ručno podešen raspored u posts.menu_order.
        // Isti redosled koristimo i ovde da akcija ne menja položaj između Postova i Kalkulacija.
        $order_by = ' ORDER BY posts.menu_order ASC, posts.post_date DESC, calculations.id DESC';
        if ($selected_year) {
            $year_condition = ' AND YEAR(calculations.action_date) = ' . $selected_year;
            $active_query .= $year_condition;
            $archive_query .= $year_condition;
        }
        if ($search === '') {
            $calculations = $wpdb->get_results($active_query . $order_by);
            $past_calculations = $wpdb->get_results($archive_query . $order_by);
        } else {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $calculations = $wpdb->get_results($wpdb->prepare($active_query . ' AND calculations.title LIKE %s' . $order_by, $like));
            $past_calculations = $wpdb->get_results($wpdb->prepare($archive_query . ' AND calculations.title LIKE %s' . $order_by, $like));
        }
        $participant_counts = [];
        foreach ($wpdb->get_results('SELECT calculation_id, COUNT(*) AS total FROM ' . LinkTema_Prijave_Database::registrations_table() . ' GROUP BY calculation_id') as $count) $participant_counts[(int) $count->calculation_id] = (int) $count->total;
        $guide_names = [];
        foreach (array_merge($calculations, $past_calculations) as $calculation) {
            $guide_names[(int) $calculation->id] = $this->guide_names_for_action((int) $calculation->post_id);
        }
        $year_registrations = $this->email_export_registrations($selected_year ?: null);
        $year_stats = [
            'registrations' => $this->registration_count_for_year($selected_year ?: null),
            'unique_participants' => count($year_registrations),
        ];
        $all_emails_export_url = wp_nonce_url(
            admin_url('admin-post.php?action=linktema_export_all_emails'),
            'linktema_export_all_emails'
        );
        $year_emails_export_url = $selected_year ? wp_nonce_url(
            admin_url('admin-post.php?action=linktema_export_year_emails&year=' . $selected_year),
            'linktema_export_year_emails_' . $selected_year
        ) : '';
        require dirname(__DIR__) . '/templates/calculations-list.php';
    }

    private function render_detail($calculation_id) {
        global $wpdb;
        $calculation = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . LinkTema_Prijave_Database::calculations_table() . ' WHERE id = %d', $calculation_id));
        if (!$calculation) wp_die('Kalkulacija ne postoji.');
        $calculation->is_cancelled = !empty($calculation->is_cancelled) || get_post_meta($calculation->post_id, '_linktema_is_cancelled', true) === '1';
        if (empty($calculation->cancellation_reason)) {
            $calculation->cancellation_reason = (string) get_post_meta($calculation->post_id, '_linktema_cancellation_reason', true);
        }
        $registrations = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . LinkTema_Prijave_Database::registrations_table() . ' WHERE calculation_id = %d ORDER BY created_at ASC, id ASC', $calculation_id));
        $base_price = $this->action_price_rsd($calculation->post_id);
        $settings = $this->email_settings();
        $deposit_amount = (float) $calculation->deposit_amount ?: (float) $settings['deposit_amount'];
        $deposit_notice = sanitize_key($_GET['deposit_notice'] ?? '');
        $risk_statement_notice = sanitize_key($_GET['risk_statement_notice'] ?? '');
        $cancellation_notice = sanitize_key($_GET['cancellation_notice'] ?? '');
        $trip_info_sent = absint($_GET['trip_info_sent'] ?? 0);
        $trip_info_failed = absint($_GET['trip_info_failed'] ?? 0);
        $trip_info_notice = sanitize_key($_GET['trip_info_notice'] ?? '');
        $cancellation_email_sent = absint($_GET['cancellation_email_sent'] ?? 0);
        $cancellation_email_failed = absint($_GET['cancellation_email_failed'] ?? 0);
        $cancellation_email_notice = sanitize_key($_GET['cancellation_email_notice'] ?? '');
        $action_report_notice = sanitize_key($_GET['action_report_notice'] ?? '');
        $trip_info_defaults = $this->trip_info_defaults($calculation->post_id);
        $trip_info = [
            'subject' => !empty($calculation->trip_info_subject) ? $calculation->trip_info_subject : $trip_info_defaults['subject'],
            'body' => !empty($calculation->trip_info_body) ? $calculation->trip_info_body : $trip_info_defaults['body'],
        ];
        $trip_info_recipients = [];
        foreach ($registrations as $registration) {
            $email = sanitize_email($registration->email);
            $email_key = strtolower($email);
            if ($email && empty($trip_info_recipients[$email_key])) {
                $name = trim($registration->first_name . ' ' . $registration->last_name);
                $trip_info_recipients[$email_key] = [
                    'name' => $name ?: 'Participant',
                    'email' => $email,
                ];
            }
        }
        $trip_info_recipient_count = count($trip_info_recipients);
        $cancellation_email_defaults = $this->cancellation_email_defaults($calculation->post_id);
        $cancellation_email = [
            'subject' => !empty($calculation->cancellation_email_subject) ? $calculation->cancellation_email_subject : $cancellation_email_defaults['subject'],
            'body' => !empty($calculation->cancellation_email_body) ? $calculation->cancellation_email_body : $cancellation_email_defaults['body'],
        ];
        $cancellation_email_recipients = $trip_info_recipients;
        $cancellation_email_recipient_count = count($cancellation_email_recipients);
        $action_report = $this->action_report_data($calculation, $registrations);
        $ips_qr = $this->ips_qr_for_calculation($calculation, $deposit_amount, $settings);
        $needs_height_weight = $this->requires_height_weight($calculation->post_id);
        $column_options = ['number'=>'#', 'first_name'=>'Ime', 'last_name'=>'Prezime', 'email'=>'Email', 'phone'=>'Telefon', 'height'=>'Visina', 'weight'=>'Težina', 'transport'=>'Prevoz', 'price'=>'Cena', 'paid'=>'Plaćeno', 'remaining'=>'Ostalo', 'note'=>'Napomena', 'action'=>'Akcije', 'minor'=>'Maloletan'];
        $saved_columns = get_post_meta($calculation->post_id, '_linktema_columns_' . $calculation_id, true);
        $visible_columns = is_array($saved_columns) ? $saved_columns : array_keys(array_diff_key($column_options, array_flip($needs_height_weight ? ['note'] : ['height', 'weight', 'note'])));
        $summary_offset = $needs_height_weight ? '63%' : '57%';
        $passengers = count(array_keys(array_column($registrations, 'transport'), 'nas_prevoz', true));
        $van_passenger_seats = $settings['van_passenger_seats'];
        $transport = $this->transport_breakdown($calculation, $settings, $passengers);
        $transport_surcharge = $transport['surcharge'];
        $total_price = $base_price * count($registrations) + $transport['revenue'];
        $export_url = wp_nonce_url(
            admin_url('admin-post.php?action=linktema_export_calculation&calculation_id=' . $calculation_id),
            'linktema_export_calculation_' . $calculation_id
        );
        require dirname(__DIR__) . '/templates/calculation-detail.php';
    }

    public function save_calculation() {
        $calculation_id = absint($_POST['calculation_id'] ?? 0);
        if (!$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_save_calculation_' . $calculation_id);
        global $wpdb;
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT post_id, fuel_price FROM {$calculations} WHERE id = %d", $calculation_id));
        if (!$calculation) wp_die('Kalkulacija ne postoji.');
        $is_cancelled = !empty($_POST['is_cancelled']) ? 1 : 0;
        $cancellation_reason = sanitize_textarea_field(wp_unslash($_POST['cancellation_reason'] ?? ''));
        if ($is_cancelled && $cancellation_reason === '') {
            wp_safe_redirect(add_query_arg(['page' => 'linktema-calculations', 'calculation_id' => $calculation_id, 'cancellation_notice' => 'reason-required'], admin_url('admin.php')));
            exit;
        }
        $transport = [
            'transport_type' => sanitize_key($_POST['transport_type'] ?? 'van'),
            'transport_surcharge_is_manual' => (int) !empty($_POST['transport_surcharge_is_manual']),
            'fuel_price' => round($this->money_value($_POST['fuel_price'] ?? $calculation->fuel_price), 2),
        ];
        if (!isset(self::TRANSPORT_TYPES[$transport['transport_type']])) wp_die('Nepoznata vrsta prevoza.');
        foreach (['estimated_distance', 'toll_cost', 'van_rental_cost', 'flight_ticket_cost', 'flight_extra_cost', 'transport_surcharge'] as $field) {
            $transport[$field] = round($this->money_value($_POST[$field] ?? ''), 2);
        }
        $transport['transport_surcharge'] = $this->transport_breakdown((object) $transport, $this->email_settings())['surcharge'];
        $saved = $wpdb->update($calculations, $transport + [
            'deposit_amount' => $this->money_value($_POST['deposit_amount'] ?? ''),
            'is_cancelled' => $is_cancelled,
            'cancellation_reason' => $is_cancelled ? $cancellation_reason : '',
        ], ['id' => $calculation_id], ['%s', '%d', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%d', '%s'], ['%d']);
        if ($saved === false) wp_die('Kalkulacija nije sačuvana. Proveri iznose i pokušaj ponovo.');
        if (isset($_POST['linktema_columns_present'])) {
            $allowed = ['number', 'first_name', 'last_name', 'email', 'phone', 'height', 'weight', 'transport', 'price', 'paid', 'remaining', 'note', 'action', 'minor'];
            $selected = array_values(array_intersect($allowed, array_map('sanitize_key', (array) ($_POST['linktema_columns'] ?? []))));
            update_post_meta((int) $calculation->post_id, '_linktema_columns_' . $calculation_id, $selected);
        }
        update_post_meta((int) $calculation->post_id, '_linktema_is_cancelled', $is_cancelled ? '1' : '0');
        update_post_meta((int) $calculation->post_id, '_linktema_cancellation_reason', $is_cancelled ? $cancellation_reason : '');
        $rows = isset($_POST['linktema_registrations']) && is_array($_POST['linktema_registrations']) ? wp_unslash($_POST['linktema_registrations']) : [];
        foreach ($rows as $id => $row) {
            $data = $this->registration_data($row);
            if ($data) $wpdb->update($registrations, $data, ['id' => absint($id), 'calculation_id' => $calculation_id], null, ['%d', '%d']);
        }
        $new = $this->registration_data(wp_unslash($_POST['linktema_new_registration'] ?? []));
        if ($new) $wpdb->insert($registrations, array_merge($new, ['post_id' => (int) $calculation->post_id, 'calculation_id' => $calculation_id, 'created_at' => current_time('mysql'), 'created_by' => get_current_user_id()]));
        wp_safe_redirect(add_query_arg(['page' => 'linktema-calculations', 'calculation_id' => $calculation_id], admin_url('admin.php')));
        exit;
    }

    public function delete_registration() {
        $id = absint($_GET['id'] ?? 0); $post_id = absint($_GET['post_id'] ?? 0); $calculation_id = absint($_GET['calculation_id'] ?? 0);
        if (!$id || !$post_id || !current_user_can('edit_post', $post_id)) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_delete_registration_' . $id);
        global $wpdb;
        $wpdb->delete(LinkTema_Prijave_Database::registrations_table(), ['id' => $id, 'post_id' => $post_id, 'calculation_id' => $calculation_id], ['%d', '%d', '%d']);
        wp_safe_redirect(add_query_arg(['page' => 'linktema-calculations', 'calculation_id' => $calculation_id], admin_url('admin.php')));
        exit;
    }

    public function delete_calculation() {
        $calculation_id = absint($_GET['calculation_id'] ?? 0);
        if (!$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_delete_calculation_' . $calculation_id);
        global $wpdb;
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT post_id FROM {$calculations} WHERE id = %d", $calculation_id));
        if (!$calculation || !current_user_can('edit_post', (int) $calculation->post_id)) wp_die('Kalkulacija ne postoji ili nemate dozvolu.');
        $wpdb->delete(LinkTema_Prijave_Database::registrations_table(), ['calculation_id' => $calculation_id], ['%d']);
        $wpdb->delete($calculations, ['id' => $calculation_id], ['%d']);
        update_post_meta((int) $calculation->post_id, '_linktema_calculation_deleted', '1');
        delete_post_meta((int) $calculation->post_id, '_linktema_is_cancelled');
        delete_post_meta((int) $calculation->post_id, '_linktema_cancellation_reason');
        wp_safe_redirect(admin_url('admin.php?page=linktema-calculations&linktema_notice=calculation-deleted'));
        exit;
    }

    public function bulk_delete_calculations() {
        if (!current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_bulk_delete_calculations');

        $bulk_action = sanitize_key($_POST['bulk_action_top'] ?? '');
        if ($bulk_action === '') $bulk_action = sanitize_key($_POST['bulk_action_bottom'] ?? '');
        if ($bulk_action !== 'trash') {
            wp_safe_redirect(admin_url('admin.php?page=linktema-calculations&linktema_tab=past&linktema_notice=no-bulk-action'));
            exit;
        }

        $ids = isset($_POST['calculation_ids']) && is_array($_POST['calculation_ids']) ? array_filter(array_map('absint', $_POST['calculation_ids'])) : [];
        if (empty($ids)) {
            wp_safe_redirect(admin_url('admin.php?page=linktema-calculations&linktema_tab=past&linktema_notice=no-calculations-selected'));
            exit;
        }

        global $wpdb;
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $deleted = 0;

        foreach ($ids as $calculation_id) {
            $calculation = $wpdb->get_row($wpdb->prepare("SELECT id, post_id FROM {$calculations} WHERE id = %d", $calculation_id));
            if (!$calculation || !current_user_can('delete_post', (int) $calculation->post_id)) continue;

            // Brisanje iz ovog ekrana uklanja celu akciju: post, kalkulaciju i učesnike.
            $wpdb->delete($registrations, ['calculation_id' => (int) $calculation->id], ['%d']);
            $wpdb->delete($calculations, ['id' => (int) $calculation->id], ['%d']);
            wp_trash_post((int) $calculation->post_id);
            $deleted++;
        }

        wp_safe_redirect(admin_url('admin.php?page=linktema-calculations&linktema_tab=past&linktema_notice=' . ($deleted ? 'calculations-deleted' : 'no-calculations-selected')));
        exit;
    }

    public function send_deposit() {
        $registration_id = absint($_GET['registration_id'] ?? 0);
        $calculation_id = absint($_GET['calculation_id'] ?? 0);
        if (!$registration_id || !$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_send_deposit_' . $registration_id);

        global $wpdb;
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$calculations} WHERE id = %d", $calculation_id));
        $registration = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$registrations} WHERE id = %d AND calculation_id = %d", $registration_id, $calculation_id));
        if (!$calculation || !$registration) wp_die('Učesnik ili kalkulacija ne postoje.');
        if (!current_user_can('edit_post', $calculation->post_id)) wp_die('Nemate dozvolu za ovu radnju.');
        if (!$registration->email) {
            $this->redirect_to_calculation($calculation_id, 'missing-email');
        }

        $settings = $this->email_settings();
        $amount = (float) $calculation->deposit_amount ?: (float) $settings['deposit_amount'];
        if (!$amount || !$settings['recipient_name'] || !$settings['account_number']) {
            $this->redirect_to_calculation($calculation_id, 'missing-payment-settings');
        }
        $payment_purpose = 'Akontacija ' . get_the_title($calculation->post_id);
        $body = "Zdravo" . ($registration->first_name ? ' ' . trim($registration->first_name) : '') . ",\n\n";
        $body .= $settings['confirmation_text'] . "\n\n";
        $body .= "Akontacija za akciju: " . get_the_title($calculation->post_id) . "\n";
        $body .= "Iznos akontacije: " . $this->money_label($amount) . " RSD\n";
        $body .= "Primalac: " . $settings['recipient_name'] . "\n";
        $body .= "Broj tekućeg računa: " . $settings['account_number'] . "\n";
        $body .= "Svrha uplate: " . $payment_purpose . "\n";
        if ($settings['contact_phone']) $body .= "\nKontakt telefon: " . $settings['contact_phone'];
        $qr = $this->ips_qr_for_calculation($calculation, $amount, $settings);
        $html_body = nl2br(esc_html($body));
        $qr_cid = '';
        if ($qr['image']) {
            $qr_cid = 'linktema-ips-' . $calculation_id . '-' . $registration_id;
            $html_body .= '<p><img src="cid:' . esc_attr($qr_cid) . '" width="180" height="180" alt="NBS IPS QR za akontaciju"><br><strong>NBS IPS QR</strong></p>';
        }
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        if ($settings['notification_email']) $headers[] = 'Reply-To: ' . $settings['notification_email'];
        $inline_qr = null;
        if ($qr_cid) {
            $inline_qr = static function ($phpmailer) use ($qr, $qr_cid) {
                $phpmailer->addStringEmbeddedImage(base64_decode($qr['image']), $qr_cid, 'nbs-ips-qr.png', 'base64', 'image/png');
            };
            add_action('phpmailer_init', $inline_qr);
        }
        $sent = wp_mail($registration->email, 'Akontacija — ' . get_the_title($calculation->post_id), $html_body, $headers);
        if ($inline_qr) remove_action('phpmailer_init', $inline_qr);
        if ($sent) $wpdb->update($registrations, ['deposit_sent_at' => current_time('mysql')], ['id' => $registration_id], ['%s'], ['%d']);
        $this->redirect_to_calculation($calculation_id, $sent ? 'sent' : 'failed');
    }

    public function send_risk_statement() {
        $registration_id = absint($_GET['registration_id'] ?? 0);
        $calculation_id = absint($_GET['calculation_id'] ?? 0);
        if (!$registration_id || !$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_send_risk_statement_' . $registration_id);

        global $wpdb;
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$calculations} WHERE id = %d", $calculation_id));
        $registration = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$registrations} WHERE id = %d AND calculation_id = %d", $registration_id, $calculation_id));
        if (!$calculation || !$registration) wp_die('Učesnik ili kalkulacija ne postoje.');
        if (!current_user_can('edit_post', (int) $calculation->post_id)) wp_die('Nemate dozvolu za ovu radnju.');
        if (!$registration->email) $this->redirect_to_calculation($calculation_id, 'risk-missing-email');

        if (!empty($registration->risk_statement_accepted_at)) {
            $sent = $this->send_risk_statement_confirmation($calculation, $registration);
            $notice = $sent ? 'pdf-resent' : 'failed';
        } else {
            $token = bin2hex(random_bytes(32));
            $wpdb->update($registrations, [
                'risk_statement_token_hash' => hash('sha256', $token),
                'risk_statement_sent_at' => current_time('mysql'),
            ], ['id' => $registration_id], ['%s', '%s'], ['%d']);
            $sent = $this->send_risk_statement_link($calculation, $registration, $token);
            $notice = $sent ? 'sent' : 'failed';
        }
        wp_safe_redirect(add_query_arg([
            'page' => 'linktema-calculations',
            'calculation_id' => $calculation_id,
            'risk_statement_notice' => $notice,
        ], admin_url('admin.php')));
        exit;
    }

    public function reset_risk_statement() {
        $registration_id = absint($_GET['registration_id'] ?? 0);
        $calculation_id = absint($_GET['calculation_id'] ?? 0);
        if (!$registration_id || !$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_reset_risk_statement_' . $registration_id);

        global $wpdb;
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$calculations} WHERE id = %d", $calculation_id));
        $registration = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$registrations} WHERE id = %d AND calculation_id = %d", $registration_id, $calculation_id));
        if (!$calculation || !$registration) wp_die('Učesnik ili kalkulacija ne postoje.');
        if (!current_user_can('edit_post', (int) $calculation->post_id)) wp_die('Nemate dozvolu za ovu radnju.');
        if (!$registration->email) $this->redirect_to_calculation($calculation_id, 'risk-missing-email');

        $token = bin2hex(random_bytes(32));
        $wpdb->update($registrations, [
            'risk_statement_sent_at' => current_time('mysql'),
            'risk_statement_token_hash' => hash('sha256', $token),
            'risk_statement_accepted_at' => null,
            'risk_identifier_type' => '',
            'risk_identifier_value' => '',
            'risk_ice_contact' => '',
            'risk_signer_name' => '',
            'risk_document_version' => '',
            'risk_document_hash' => '',
        ], ['id' => $registration_id], ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s'], ['%d']);
        $sent = $this->send_risk_statement_link($calculation, $registration, $token);
        wp_safe_redirect(add_query_arg([
            'page' => 'linktema-calculations',
            'calculation_id' => $calculation_id,
            'risk_statement_notice' => $sent ? 'form-resent' : 'failed',
        ], admin_url('admin.php')));
        exit;
    }

    public function view_risk_statement_pdf() {
        $this->serve_risk_statement_pdf(false);
    }

    public function download_risk_statement_pdf() {
        $this->serve_risk_statement_pdf(true);
    }

    private function serve_risk_statement_pdf($download) {
        $registration_id = absint($_GET['registration_id'] ?? 0);
        $calculation_id = absint($_GET['calculation_id'] ?? 0);
        if (!$registration_id || !$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_risk_statement_pdf_' . $registration_id);
        global $wpdb;
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $registration = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$registrations} WHERE id = %d AND calculation_id = %d", $registration_id, $calculation_id));
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$calculations} WHERE id = %d", $calculation_id));
        if (!$registration || !$calculation || empty($registration->risk_statement_accepted_at)) wp_die('Prihvaćena izjava nije pronađena.');
        if (!current_user_can('edit_post', (int) $calculation->post_id)) wp_die('Nemate dozvolu za ovu radnju.');

        $document = $this->risk_statement_document_data($calculation, $registration, [
            'identifier_type' => $registration->risk_identifier_type,
            'identifier_value' => $registration->risk_identifier_value,
            'ice_contact' => $registration->risk_ice_contact,
            'signer_name' => $registration->risk_signer_name,
            'is_minor' => !empty($registration->risk_is_minor),
            'accepted_at' => $registration->risk_statement_accepted_at,
        ]);
        $pdf = $this->risk_statement_pdf($document, $registration->risk_document_hash ?: $this->risk_statement_document_hash($document));
        if ($pdf === '') wp_die('PDF trenutno nije moguće generisati.');
        $filename = 'Izjava o rizicima.pdf';
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($pdf));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $filename . '"');
        echo $pdf;
        exit;
    }

    public function send_trip_info() {
        $calculation_id = absint($_POST['calculation_id'] ?? 0);
        if (!$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_send_trip_info_' . $calculation_id);

        global $wpdb;
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$calculations} WHERE id = %d", $calculation_id));
        if (!$calculation || !current_user_can('edit_post', (int) $calculation->post_id)) wp_die('Kalkulacija ne postoji ili nemate dozvolu.');

        $mode = sanitize_key($_POST['trip_info_mode'] ?? 'send');
        $subject = sanitize_text_field(wp_unslash($_POST['trip_info_subject'] ?? ''));
        $body = sanitize_textarea_field(wp_unslash($_POST['trip_info_body'] ?? ''));
        if ($subject === '' || $body === '') wp_die('Unesi naslov i tekst mejla.');

        $wpdb->update($calculations, [
            'trip_info_subject' => $subject,
            'trip_info_body' => $body,
        ], ['id' => $calculation_id], ['%s', '%s'], ['%d']);

        if ($mode === 'save') {
            wp_safe_redirect(add_query_arg([
                'page' => 'linktema-calculations',
                'calculation_id' => $calculation_id,
                'trip_info_notice' => 'saved',
            ], admin_url('admin.php')));
            exit;
        }

        $emails = [];
        foreach ($wpdb->get_col($wpdb->prepare("SELECT email FROM {$registrations} WHERE calculation_id = %d AND email <> ''", $calculation_id)) as $email) {
            $email = sanitize_email($email);
            if ($email) $emails[strtolower($email)] = $email;
        }

        $selected_recipients = array_map('sanitize_email', (array) ($_POST['trip_info_recipients'] ?? []));
        $selected_recipients = array_filter(array_map('strtolower', $selected_recipients));
        $selected_recipients = array_flip($selected_recipients);
        $emails = array_filter($emails, static function ($email, $email_key) use ($selected_recipients) {
            return isset($selected_recipients[$email_key]);
        }, ARRAY_FILTER_USE_BOTH);

        if (!$emails) wp_die('Izaberi najmanje jednog primaoca.');

        $settings = $this->email_settings();
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        if ($settings['notification_email']) $headers[] = 'Reply-To: ' . $settings['notification_email'];
        $html_body = wpautop(make_clickable(esc_html($body)));
        $sent = 0;
        $failed = 0;
        foreach ($emails as $email) {
            if (wp_mail($email, $subject, $html_body, $headers)) $sent++;
            else $failed++;
        }

        wp_safe_redirect(add_query_arg([
            'page' => 'linktema-calculations',
            'calculation_id' => $calculation_id,
            'trip_info_sent' => $sent,
            'trip_info_failed' => $failed,
        ], admin_url('admin.php')));
        exit;
    }

    public function send_cancellation_email() {
        $calculation_id = absint($_POST['calculation_id'] ?? 0);
        if (!$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_send_cancellation_email_' . $calculation_id);

        global $wpdb;
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$calculations} WHERE id = %d", $calculation_id));
        if (!$calculation || !current_user_can('edit_post', (int) $calculation->post_id)) wp_die('Kalkulacija ne postoji ili nemate dozvolu.');
        $already_cancelled = !empty($calculation->is_cancelled) || get_post_meta($calculation->post_id, '_linktema_is_cancelled', true) === '1';
        if (!$already_cancelled) {
            $is_cancelled = !empty($_POST['cancellation_is_cancelled']);
            $cancellation_reason = sanitize_textarea_field(wp_unslash($_POST['cancellation_reason'] ?? ''));
            if (!$is_cancelled || $cancellation_reason === '') wp_die('Prvo označi akciju kao otkazanu i unesi razlog.');
            $wpdb->update($calculations, [
                'is_cancelled' => 1,
                'cancellation_reason' => $cancellation_reason,
            ], ['id' => $calculation_id], ['%d', '%s'], ['%d']);
            update_post_meta((int) $calculation->post_id, '_linktema_is_cancelled', '1');
            update_post_meta((int) $calculation->post_id, '_linktema_cancellation_reason', $cancellation_reason);
        }

        $mode = sanitize_key($_POST['cancellation_email_mode'] ?? 'send');
        $subject = sanitize_text_field(wp_unslash($_POST['cancellation_email_subject'] ?? ''));
        $body = sanitize_textarea_field(wp_unslash($_POST['cancellation_email_body'] ?? ''));
        if ($subject === '' || $body === '') wp_die('Unesi naslov i tekst mejla.');

        $wpdb->update($calculations, [
            'cancellation_email_subject' => $subject,
            'cancellation_email_body' => $body,
        ], ['id' => $calculation_id], ['%s', '%s'], ['%d']);

        if ($mode === 'save') {
            wp_safe_redirect(add_query_arg([
                'page' => 'linktema-calculations',
                'calculation_id' => $calculation_id,
                'cancellation_email_notice' => 'saved',
            ], admin_url('admin.php')));
            exit;
        }

        $recipients = [];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT first_name, email FROM {$registrations} WHERE calculation_id = %d AND email <> '' ORDER BY created_at ASC, id ASC", $calculation_id)) as $recipient) {
            $email = sanitize_email($recipient->email);
            $email_key = strtolower($email);
            if ($email && empty($recipients[$email_key])) {
                $recipients[$email_key] = [
                    'email' => $email,
                    'first_name' => sanitize_text_field($recipient->first_name),
                ];
            }
        }

        $settings = $this->email_settings();
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        if ($settings['notification_email']) $headers[] = 'Reply-To: ' . $settings['notification_email'];
        $sent = 0;
        $failed = 0;
        foreach ($recipients as $recipient) {
            $greeting = 'Pozdrav' . ($recipient['first_name'] ? ' ' . $recipient['first_name'] : '') . ",\n\n";
            $html_body = wpautop(make_clickable(esc_html($greeting . $body)));
            if (wp_mail($recipient['email'], $subject, $html_body, $headers)) $sent++;
            else $failed++;
        }

        wp_safe_redirect(add_query_arg([
            'page' => 'linktema-calculations',
            'calculation_id' => $calculation_id,
            'cancellation_email_sent' => $sent,
            'cancellation_email_failed' => $failed,
        ], admin_url('admin.php')));
        exit;
    }

    public function save_action_report() {
        $calculation_id = absint($_POST['calculation_id'] ?? 0);
        if (!$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_save_action_report_' . $calculation_id);

        global $wpdb;
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$calculations} WHERE id = %d", $calculation_id));
        if (!$calculation || !current_user_can('edit_post', (int) $calculation->post_id)) wp_die('Kalkulacija ne postoji ili nemate dozvolu.');

        $input = wp_unslash($_POST['action_report'] ?? []);
        $report = [
            'mountain' => sanitize_text_field($input['mountain'] ?? ''),
            'action_name' => sanitize_text_field($input['action_name'] ?? ''),
            'dates' => sanitize_text_field($input['dates'] ?? ''),
            'departure' => sanitize_text_field($input['departure'] ?? ''),
            'return' => sanitize_text_field($input['return'] ?? ''),
            'max_altitude' => sanitize_text_field($input['max_altitude'] ?? ''),
            'ascent' => sanitize_text_field($input['ascent'] ?? ''),
            'descent' => sanitize_text_field($input['descent'] ?? ''),
            'distance' => sanitize_text_field($input['distance'] ?? ''),
            'participants' => absint($input['participants'] ?? 0),
            'same_actions' => absint($input['same_actions'] ?? 0),
            'description' => sanitize_textarea_field($input['description'] ?? ''),
        ];
        update_post_meta((int) $calculation->post_id, '_linktema_action_report', $report);

        wp_safe_redirect(add_query_arg([
            'page' => 'linktema-calculations',
            'calculation_id' => $calculation_id,
            'action_report_notice' => 'saved',
        ], admin_url('admin.php')));
        exit;
    }

    private function action_report_data($calculation, $registrations) {
        $post_id = (int) $calculation->post_id;
        $field_value = static function ($field_name) use ($post_id) {
            $value = function_exists('get_field') ? get_field($field_name, $post_id, false) : null;
            if ($value === null || $value === false || $value === '') $value = get_post_meta($post_id, $field_name, true);
            return is_scalar($value) ? trim((string) $value) : '';
        };
        $report_dates = $this->report_date_range($post_id, $field_value('hero_date'));
        $mountain = $field_value('mountain');
        $action_name = html_entity_decode(wp_strip_all_tags(get_the_title($post_id)), ENT_QUOTES, get_bloginfo('charset'));
        $same_actions = $this->matching_action_count_for_year($calculation);
        $defaults = [
            'mountain' => $mountain,
            'action_name' => $action_name,
            'dates' => $report_dates,
            'departure' => '',
            'return' => '',
            'max_altitude' => '',
            'ascent' => '',
            'descent' => '',
            'distance' => '',
            'participants' => count($registrations),
            'same_actions' => $same_actions,
            'description' => trim(html_entity_decode(wp_strip_all_tags((string) get_post_field('post_content', $post_id)), ENT_QUOTES, get_bloginfo('charset'))),
        ];
        $saved = get_post_meta($post_id, '_linktema_action_report', true);
        if (!is_array($saved)) return $defaults;
        foreach ($defaults as $key => $value) {
            if (array_key_exists($key, $saved)) $defaults[$key] = $saved[$key];
        }
        // Planina uvek prati aktuelni ACF podatak sa akcije.
        $defaults['mountain'] = $mountain;
        $defaults['dates'] = $report_dates;
        $defaults['same_actions'] = $same_actions;
        // Ukloni raniji automatski dodatak „Planina —” iz već sačuvanih izveštaja.
        $legacy_suffix = ' — ' . $action_name;
        if ($legacy_suffix !== '' && substr((string) $defaults['action_name'], -strlen($legacy_suffix)) === $legacy_suffix) {
            $defaults['action_name'] = $action_name;
        }
        return $defaults;
    }

    private function matching_action_count_for_year($calculation) {
        $year = absint(substr((string) $this->action_date_for_post((int) $calculation->post_id), 0, 4));
        if (!$year) $year = (int) current_time('Y');

        $terms = wp_get_post_terms((int) $calculation->post_id, 'category', ['fields' => 'ids']);
        if (is_wp_error($terms) || !$terms) return 0;

        $root_term_ids = [];
        foreach (array_map('absint', $terms) as $term_id) {
            $ancestors = get_ancestors($term_id, 'category', 'taxonomy');
            $root_term_ids[] = $ancestors ? absint(end($ancestors)) : $term_id;
        }
        $category_term_ids = [];
        foreach (array_unique(array_filter($root_term_ids)) as $root_term_id) {
            $category_term_ids[] = $root_term_id;
            $children = get_term_children($root_term_id, 'category');
            if (!is_wp_error($children)) $category_term_ids = array_merge($category_term_ids, array_map('absint', $children));
        }
        $category_term_ids = array_values(array_unique(array_filter($category_term_ids)));
        if (!$category_term_ids) return 0;

        $post_ids = get_posts([
            'post_type' => 'post',
            // Kalkulacija postoji i za klon koji WordPress napravi kao nacrt,
            // zato statistika mora da vidi iste statuse kao i lista kalkulacija.
            'post_status' => ['publish', 'future', 'draft', 'pending', 'private', 'archived'],
            'posts_per_page' => -1,
            'fields' => 'ids',
            'tax_query' => [[
                'taxonomy' => 'category',
                'field' => 'term_id',
                'terms' => $category_term_ids,
                'operator' => 'IN',
            ]],
        ]);
        $count = 0;
        $today = wp_date('Y-m-d');
        foreach ($post_ids as $post_id) {
            if (get_post_meta($post_id, '_linktema_is_cancelled', true) === '1') continue;
            $action_date = $this->action_date_for_post((int) $post_id);
            if (!$action_date || absint(substr($action_date, 0, 4)) !== $year) continue;

            // Ako postoji završni datum, akcija je završena tek tada.
            // Planirane i akcije koje još traju ne ulaze u broj izvedenih akcija.
            $completion_date = $this->action_end_date_for_post((int) $post_id) ?: $action_date;
            if ($completion_date >= $today) continue;

            $count++;
        }
        return $count;
    }

    public function render_risk_statement_form() {
        $token = isset($_REQUEST['est_risk']) ? strtolower((string) wp_unslash($_REQUEST['est_risk'])) : (isset($_REQUEST['linktema_risk']) ? strtolower((string) wp_unslash($_REQUEST['linktema_risk'])) : '');
        if ($token === '') return;
        nocache_headers();
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) $this->render_risk_statement_error(404, 'Link za izjavu nije važeći.');

        global $wpdb;
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $registration = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$registrations} WHERE risk_statement_token_hash = %s", hash('sha256', $token)));
        if (!$registration) $this->render_risk_statement_error(404, 'Link za izjavu nije pronađen ili više nije aktivan.');
        $calculation = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$calculations} WHERE id = %d", $registration->calculation_id));
        if (!$calculation) $this->render_risk_statement_error(404, 'Akcija nije pronađena.');

        $notice = '';
        $error = '';
        $input = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($registration->risk_statement_accepted_at)) {
            check_admin_referer('linktema_accept_risk_statement_' . $token);
            $input = wp_unslash($_POST['risk_statement'] ?? []);
            $identifier_type = sanitize_key($input['identifier_type'] ?? '');
            $identifier_value = sanitize_text_field($input['identifier_value'] ?? '');
            $ice_contact = sanitize_text_field($input['ice_contact'] ?? '');
            $signer_name = sanitize_text_field($input['signer_name'] ?? '');
            $is_minor = !empty($registration->risk_is_minor) ? 1 : 0;
            if (!in_array($identifier_type, ['pss_card', 'id_card'], true) || $identifier_value === '' || $ice_contact === '' || $signer_name === '' || empty($input['accepted'])) {
                $error = 'Popuni sva polja i potvrdi da prihvataš izjavu.';
            } else {
                $accepted_at = current_time('mysql');
                $document = $this->risk_statement_document_data($calculation, $registration, compact('identifier_type', 'identifier_value', 'ice_contact', 'signer_name', 'is_minor', 'accepted_at'));
                $document_hash = $this->risk_statement_document_hash($document);
                $wpdb->update($registrations, [
                    'risk_statement_accepted_at' => $accepted_at,
                    'risk_is_minor' => $is_minor,
                    'risk_identifier_type' => $identifier_type,
                    'risk_identifier_value' => $identifier_value,
                    'risk_ice_contact' => $ice_contact,
                    'risk_signer_name' => $signer_name,
                    'risk_document_version' => $document['version'],
                    'risk_document_hash' => $document_hash,
                ], ['id' => $registration->id], ['%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s'], ['%d']);
                $registration->risk_statement_accepted_at = $accepted_at;
                $registration->risk_is_minor = $is_minor;
                $registration->risk_identifier_type = $identifier_type;
                $registration->risk_identifier_value = $identifier_value;
                $registration->risk_ice_contact = $ice_contact;
                $registration->risk_signer_name = $signer_name;
                $registration->risk_document_version = $document['version'];
                $registration->risk_document_hash = $document_hash;
                $notice = $this->send_risk_statement_confirmation($calculation, $registration) ? 'Izjava je prihvaćena. Potvrda sa PDF dokumentom poslata je na vaš mejl.' : 'Izjava je prihvaćena. PDF potvrda trenutno nije poslata, ali je dostupna organizatoru.';
            }
        }

        $form_values = [
            'identifier_type' => $input['identifier_type'] ?? ($registration->risk_identifier_type ?: 'pss_card'),
            'identifier_value' => $input['identifier_value'] ?? $registration->risk_identifier_value,
            'ice_contact' => $input['ice_contact'] ?? $registration->risk_ice_contact,
            'signer_name' => $input['signer_name'] ?? $registration->risk_signer_name,
            'is_minor' => !empty($registration->risk_is_minor),
        ];
        $document = $this->risk_statement_document_data($calculation, $registration, $form_values);
        $sections = $this->risk_statement_sections();
        require dirname(__DIR__) . '/templates/risk-statement-form.php';
        exit;
    }

    private function render_risk_statement_error($status, $message) {
        status_header($status);
        wp_die(esc_html($message), 'Izjava o rizicima', ['response' => $status]);
    }

    private function send_risk_statement_link($calculation, $registration, $token) {
        $settings = $this->email_settings();
        $url = add_query_arg('est_risk', rawurlencode($token), home_url('/'));
        $name = !empty($registration->risk_is_minor) ? '' : trim($registration->first_name);
        $participant_name = trim($registration->first_name . ' ' . $registration->last_name);
        $title = html_entity_decode(wp_strip_all_tags(get_the_title($calculation->post_id)), ENT_QUOTES, get_bloginfo('charset'));
        $body = '<p>Pozdrav' . ($name ? ' ' . esc_html($name) : '') . ',</p>';
        $body .= !empty($registration->risk_is_minor)
            ? '<p>Molimo da za maloletnog učesnika <strong>' . esc_html($participant_name) . '</strong> pre akcije <strong>' . esc_html($title) . '</strong> popunite i prihvatite Izjavu o rizicima i prihvatanju odgovornosti.</p>'
            : '<p>Molimo da pre akcije <strong>' . esc_html($title) . '</strong> popunite i prihvatite Izjavu o rizicima i prihvatanju odgovornosti.</p>';
        $body .= '<p><a href="' . esc_url($url) . '">Otvori izjavu o rizicima</a></p>';
        $body .= '<p>Link je namenjen samo vama. Nakon potvrde dobićete popunjen PDF mejlom.</p><p>Ajduk.</p>';
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        if ($settings['notification_email']) $headers[] = 'Reply-To: ' . $settings['notification_email'];
        return wp_mail($registration->email, 'Izjava o rizicima — ' . $title, $body, $headers);
    }

    private function send_risk_statement_confirmation($calculation, $registration) {
        $document = $this->risk_statement_document_data($calculation, $registration, [
            'identifier_type' => $registration->risk_identifier_type,
            'identifier_value' => $registration->risk_identifier_value,
            'ice_contact' => $registration->risk_ice_contact,
            'signer_name' => $registration->risk_signer_name,
            'is_minor' => !empty($registration->risk_is_minor),
            'accepted_at' => $registration->risk_statement_accepted_at,
        ]);
        $pdf = $this->risk_statement_pdf($document, $registration->risk_document_hash ?: $this->risk_statement_document_hash($document));
        if ($pdf === '') return false;
        $temporary_file = tempnam(get_temp_dir(), 'linktema-risk-');
        if (!$temporary_file) return false;
        $file = $temporary_file . '.pdf';
        @rename($temporary_file, $file);
        if (file_put_contents($file, $pdf) === false) {
            @unlink($file);
            return false;
        }
        $title = html_entity_decode(wp_strip_all_tags(get_the_title($calculation->post_id)), ENT_QUOTES, get_bloginfo('charset'));
        $settings = $this->email_settings();
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        if ($settings['notification_email']) $headers[] = 'Reply-To: ' . $settings['notification_email'];
        $attach_pdf = static function ($phpmailer) use ($file) {
            try {
                $phpmailer->addAttachment($file, 'Izjava o rizicima.pdf', 'base64', 'application/pdf');
            } catch (\Exception $exception) {
                // wp_mail će prijaviti neuspeh slanja ako mailer ne može da doda prilog.
            }
        };
        add_action('phpmailer_init', $attach_pdf);
        $sent = wp_mail($registration->email, 'Potvrda izjave o rizicima — ' . $title, '<p>U prilogu je popunjena Izjava o rizicima i prihvatanju odgovornosti.</p><p>Ajduk.</p>', $headers);
        remove_action('phpmailer_init', $attach_pdf);
        @unlink($file);
        return $sent;
    }

    private function guide_names_for_action($post_id) {
        $guide_ids = get_post_meta($post_id, '_linktema_plan_guide_ids', true);
        $guide_ids = is_array($guide_ids) ? array_filter(array_map('absint', $guide_ids)) : [];
        if (!$guide_ids) $guide_ids = [(int) get_post_field('post_author', $post_id)];
        $names = [];
        foreach ($guide_ids as $guide_id) {
            $guide = get_userdata($guide_id);
            if ($guide) $names[] = $guide->display_name;
        }
        return $names ? implode(', ', $names) : '____________________';
    }

    private function risk_statement_document_data($calculation, $registration, $input = []) {
        $post_id = (int) $calculation->post_id;
        $identifier_type = $input['identifier_type'] ?? '';
        return [
            'version' => 'v1',
            'club' => 'PK „Extreme Summit Team“, Ljubinke Bobić 6/10, 11000 Beograd, PIB: 103098141',
            'action_name' => html_entity_decode(wp_strip_all_tags(get_the_title($post_id)), ENT_QUOTES, get_bloginfo('charset')),
            'action_date' => $this->report_date_range($post_id, 'Datum će biti potvrđen naknadno.'),
            'guide_names' => $this->guide_names_for_action($post_id),
            'participant_name' => trim($registration->first_name . ' ' . $registration->last_name),
            'identifier_type' => $identifier_type,
            'identifier_label' => 'Broj planinarske kartice/LK',
            'identifier_value' => (string) ($input['identifier_value'] ?? ''),
            'ice_contact' => (string) ($input['ice_contact'] ?? ''),
            'signer_name' => (string) ($input['signer_name'] ?? ''),
            'is_minor' => !empty($input['is_minor']),
            'accepted_at' => (string) ($input['accepted_at'] ?? ''),
        ];
    }

    private function risk_statement_sections() {
        return [
            ['title' => '1. SVEST O PRIRODI AKTIVNOSTI I OBJEKTIVNIM RIZICIMA', 'items' => [
                'Razumem i prihvatam da ova planinarska tura uključuje objektivne rizike po život, zdravlje i telesni integritet, te da se izvodi na terenima koji mogu biti vremenski i prostorno udaljeni od mogućnosti brzog pružanja medicinske pomoći i spasavanja.',
                'Potvrđujem da sam pre stupanja na turu primio/la detaljan program i informacije o zahtevnosti terena, vremenskim uslovima i potrebnoj opremi, te da na turu stupam svojevoljno i sa punom svešću o predvidivim i nepredvidivim rizicima prirode.',
            ]],
            ['title' => '2. ZDRAVSTVENA I PSIHO-FIZIČKA SPREMNOST', 'items' => [
                'Izjavljujem da sam fizički i psihički spreman/na za napore koje ova tura zahteva i da sam vodiča blagovremeno informisao/la o svim aspektima svog zdravstvenog stanja koji mogu uticati na bezbedno učešće.',
                'Prihvatam rizike od povreda, pogoršanja zdravstvenog stanja ili bolesti usled fizičkog opterećenja i nepovoljnih vremenskih prilika na terenu.',
            ]],
            ['title' => '3. OBAVEZE UČESNIKA I OVLAŠĆENJA VODIČA', 'items' => [
                'Obavezujem se da ću se tokom trajanja ture u potpunosti pridržavati svih uputstava i odluka vodiča, kao i Pravilnika o bezbednosti PSS-a.',
                'Razumem i saglasan/na sam da mogu biti udaljen/a sa ture ili da ruta može biti izmenjena iz bezbednosnih razloga, u slučaju neposlušanja i neodgovarajuće opreme, psihofizičke nespremnosti ili nepoštovanja uputstava vodiča, bez prava na povraćaj novčanih sredstava.',
            ]],
            ['title' => '4. ISKLJUČENJE ODGOVORNOSTI', 'items' => [
                'Potvrđujem da organizator PK „Extreme Summit Team“, vodič ture i njihovi saradnici ne mogu biti odgovorni za bilo kakvu povredu, narušavanje zdravlja, smrt ili imovinsku štetu pretrpljenu usled više sile, objektivnih opasnosti prirode, vlastite nepažnje ili nepoštovanja uputstava vodiča.',
                'Ova izjava primenjuje se u granicama propisanim Zakonom o obligacionim odnosima RS i ne isključuje odgovornost nastalu namerom ili krajnjom nepažnjom organizatora ili vodiča.',
            ]],
        ];
    }

    private function risk_statement_document_hash($document) {
        $payload = [
            'version' => $document['version'],
            'document' => $document,
            'sections' => $this->risk_statement_sections(),
        ];
        return hash('sha256', wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function risk_statement_pdf($document, $document_hash) {
        $autoload = dirname(__DIR__) . '/lib/dompdf/autoload.inc.php';
        if (!is_readable($autoload)) return '';
        require_once $autoload;
        if (!class_exists('Dompdf\\Dompdf')) return '';
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('chroot', dirname(__DIR__));
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($this->risk_statement_pdf_html($document, $document_hash), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return $dompdf->output();
    }

    private function risk_statement_pdf_html($document, $document_hash) {
        $escape = static function ($value) { return esc_html((string) $value); };
        $logo_path = get_stylesheet_directory() . '/assets/logo.png';
        $logo = is_readable($logo_path) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logo_path)) : '';
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:10mm 14mm 15mm}body{font-family:DejaVu Sans,sans-serif;color:#999;font-size:10px;line-height:1.3}.wrap{position:relative;min-height:272mm}.logo-wrap{text-align:center;margin:0 0 8px}.logo{width:104px;height:auto}.club{text-align:center;color:#111;font-size:10.4px;font-weight:bold;margin:0 0 24px}.title{text-align:center;color:#111;font-size:16px;font-weight:bold;margin:0 0 20px}.data{width:100%;border-collapse:collapse;margin:0 0 22px}.data td{padding:3px 0;vertical-align:top;white-space:nowrap}.line{display:inline-block;vertical-align:bottom;border-bottom:1px dashed #aaa;color:#777}.line.action{width:350px}.line.guide{width:138px}.line.name{width:195px}.line.card{width:105px}.line.ice{width:130px}.section{margin:12px 0}.section strong{display:block;margin-bottom:2px;font-size:10px;font-weight:normal}.section p{margin:1px 0}.statement{margin:16px 0 0}.signatures{position:absolute;right:0;bottom:0;left:0;color:#999;font-size:9.6px}.signature-row{display:table;width:100%;margin-top:18px}.signature{display:table-cell;width:50%;vertical-align:top}.signature.right{text-align:right}.signature-name{display:inline-block;width:220px;padding-bottom:3px;text-align:center;color:#666}.signature-line{display:inline-block;width:220px;border-top:1px solid #aaa;padding-top:3px;text-align:center}.signature-hash{display:inline-block;width:220px;margin-top:3px;text-align:center;font-family:monospace;font-size:5.8px;line-height:1.15;word-break:break-all;color:#aaa}.legal{margin-top:20px;border-top:1px solid #aaa;padding-top:5px;font-size:8.5px}</style></head><body><div class="wrap">';
        if ($logo) $html .= '<div class="logo-wrap"><img class="logo" src="' . $logo . '" alt="EST"></div>';
        $html .= '<div class="club">' . $escape($document['club']) . '</div><div class="title">IZJAVA O RIZICIMA I PRIHVATANJU ODGOVORNOSTI</div>';
        $html .= '<table class="data"><tr><td>Naziv akcije i datum održavanja: <span class="line action">' . $escape($document['action_name'] . ', ' . $document['action_date']) . '</span> Ime vodiča: <span class="line guide">' . $escape($document['guide_names']) . '</span></td></tr><tr><td>Ime i prezime: <span class="line name">' . $escape($document['participant_name']) . '</span> ' . $escape($document['identifier_label']) . ': <span class="line card">' . $escape($document['identifier_value']) . '</span> ICE Kontakt: <span class="line ice">' . $escape($document['ice_contact']) . '</span></td></tr></table>';
        foreach ($this->risk_statement_sections() as $section) {
            $html .= '<div class="section"><strong>' . $escape($section['title']) . '</strong>';
            foreach ($section['items'] as $item) $html .= '<p>- ' . $escape($item) . '</p>';
            $html .= '</div>';
        }
        $acceptance_statement = !empty($document['is_minor'])
            ? 'Izjava o prihvatanju: Kao roditelj / zakonski zastupnik maloletnog učesnika potvrđujem da sam iscrpno pročitao/la i razumeo/la ovu izjavu, te prihvatam sve u njoj navedene uslove i rizike u ime maloletnog učesnika.'
            : 'Izjava o prihvatanju: Potvrđujem da sam punoletan/na i pravno ovlašćen/a za potpisivanje ove izjave, da sam je iscrpno pročitao/la, razumeo/la i da u svoje ime i u ime svojih naslednika prihvatam sve u njoj navedene uslove.';
        $html .= '<div class="statement">' . $escape($acceptance_statement) . '</div>';
        $participant_signature = '<span class="signature-line">Potpis učesnika planinarske ture<br>(Za punoletna lica)</span>';
        $guardian_signature = '<span class="signature-line">Potpis roditelja / zakonskog zastupnika<br>(Obavezno ako je učesnik maloletan)</span>';
        if (!empty($document['is_minor'])) {
            $guardian_signature = '<span class="signature-name">' . $escape($document['signer_name']) . '</span><br>' . $guardian_signature . '<br><span class="signature-hash">' . $escape($document_hash) . '</span>';
        } else {
            $participant_signature = '<span class="signature-name">' . $escape($document['signer_name']) . '</span><br>' . $participant_signature . '<br><span class="signature-hash">' . $escape($document_hash) . '</span>';
        }
        $html .= '<div class="signatures"><div class="signature-row"><div class="signature">' . $participant_signature . '</div><div class="signature right">' . $guardian_signature . '</div></div><div class="legal">Dokument je usklađen sa Zakonom o sportu RS, Pravilnikom o bezbednosti PSS-a i Zakonom o obligacionim odnosima RS.</div></div></div></body></html>';
        return $html;
    }

    private function cancellation_email_defaults($post_id) {
        $title = html_entity_decode(wp_strip_all_tags(get_the_title($post_id)), ENT_QUOTES, get_bloginfo('charset'));
        return [
            'subject' => 'OTKAZIVANJE - ' . $title,
            'body' => "Vedro,\nAjduk.",
        ];
    }

    private function trip_info_defaults($post_id) {
        $title = html_entity_decode(wp_strip_all_tags(get_the_title($post_id)), ENT_QUOTES, get_bloginfo('charset'));
        $date = function_exists('get_field') ? (string) get_field('hero_date', $post_id) : '';
        if ($date === '') $date = (string) get_post_meta($post_id, 'hero_date', true);
        $equipment = function_exists('get_field') ? get_field('equipement', $post_id, false) : null;
        if ($equipment === null || $equipment === false || $equipment === '') {
            $equipment = get_post_meta($post_id, 'equipement', true);
        }
        // ACF repeater/group može čuvati tekst u ključevima poput equipment_0_text.
        if ($equipment === '' || $equipment === false || $equipment === null || is_numeric($equipment)) {
            $equipment_parts = [];
            foreach (get_post_meta($post_id) as $meta_key => $meta_values) {
                if (strpos($meta_key, '_') === 0 || stripos($meta_key, 'equipement') === false) continue;
                foreach ((array) $meta_values as $meta_value) {
                    if (is_scalar($meta_value) && !is_numeric($meta_value) && trim((string) $meta_value) !== '') {
                        $equipment_parts[] = (string) $meta_value;
                    }
                }
            }
            if ($equipment_parts) $equipment = implode("\n", $equipment_parts);
        }
        if (is_array($equipment)) {
            $parts = [];
            $collect_equipment_text = static function ($value) use (&$collect_equipment_text, &$parts) {
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $parts[] = (string) $value;
                } elseif (is_array($value)) {
                    foreach ($value as $item) $collect_equipment_text($item);
                }
            };
            $collect_equipment_text($equipment);
            $equipment = implode("\n", $parts);
        }
        $equipment = is_scalar($equipment) ? (string) $equipment : '';
        $equipment = preg_replace('/<\/(?:p|div|li|h[1-6])>|<br\s*\/?\s*>/i', "\n", $equipment);
        $equipment = html_entity_decode(wp_strip_all_tags($equipment), ENT_QUOTES, get_bloginfo('charset'));
        $equipment = trim((string) preg_replace("/\n{3,}/", "\n\n", $equipment));
        $body = "Pozdrav svima,\n\n";
        $body .= "Par informacija pred put na " . $title . ".\n\n";
        if ($date !== '') $body .= "Termin: " . $date . "\n\n";
        $body .= "POLAZAK\n\n";
        $body .= "Parking, Sava centar 16h. Idemo kombijem nas 6, iz BG-a. Ekipa iz Čačka, čujemo se usput za prolazno vreme i mesto čekanja u zavisnosti od graničnog prelaza.\n";
        $body .= "Što se tiče graničnih prelaza videćemo sutra kako ćemo u zavisnosti od gužve pa ćemo se tako i dogovarati. Dve su opcije, Ribarice (preko Novog Pazara) ili na Brodarevo.\n";
        $body .= "Toma će nas čekati u Stavni.\n\n";
        $body .= "Svakako ovo je lokacija gde spavamo u slučaju da se zagubite:\n";
        $body .= "https://maps.app.goo.gl/pxvRnraQTEfrUtLs5\n\n";
        $body .= "VREME\n\n";
        $body .= "Reklo bi se odlično.\n";
        $body .= "Subota: 18-20 C, za sada sunčano i umeren zapadni vetar (taman da nas malo rashladi).\n";
        $body .= "Nedelja: Umereno oblačno, umereni sever-severoistok.\n\n";
        $body .= "OPREMA\n\n";
        $body .= ($equipment !== '' ? $equipment : '[Oprema nije uneta u akciji.]') . "\n\nAjduk.";
        return [
            'subject' => $title . ' — info pred put',
            'body' => $body,
        ];
    }

    private function redirect_to_calculation($calculation_id, $notice) {
        wp_safe_redirect(add_query_arg(['page' => 'linktema-calculations', 'calculation_id' => $calculation_id, 'deposit_notice' => $notice], admin_url('admin.php')));
        exit;
    }

    public function export_calculation() {
        $calculation_id = absint($_GET['calculation_id'] ?? 0);
        if (!$calculation_id || !current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_export_calculation_' . $calculation_id);

        global $wpdb;
        $calculation = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . LinkTema_Prijave_Database::calculations_table() . ' WHERE id = %d', $calculation_id));
        if (!$calculation) wp_die('Kalkulacija ne postoji.');
        $registrations = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . LinkTema_Prijave_Database::registrations_table() . ' WHERE calculation_id = %d ORDER BY created_at ASC, id ASC', $calculation_id));
        $base_price = $this->action_price_rsd($calculation->post_id);
        $transport_surcharge = $this->transport_breakdown($calculation, $this->email_settings())['surcharge'];
        $technical = $this->requires_height_weight($calculation->post_id);
        $filename = sanitize_title(get_the_title($calculation->post_id)) ?: 'kalkulacija';

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '-kalkulacija.csv"');
        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");
        $header = ['#', 'Ime', 'Prezime', 'Email', 'Telefon'];
        if ($technical) $header = array_merge($header, ['Visina', 'Težina']);
        $header = array_merge($header, ['Prevoz', 'Cena', 'Plaćeno', 'Ostalo']);
        fputcsv($output, $header, ';', '"', '\\');

        $total = 0;
        foreach ($registrations as $index => $registration) {
            $row_price = $base_price + ($registration->transport === 'nas_prevoz' ? $transport_surcharge : 0);
            $total += $row_price;
            $row = [$index + 1, $registration->first_name, $registration->last_name, $registration->email, $registration->phone];
            if ($technical) $row = array_merge($row, [$registration->height, $registration->weight]);
            $row = array_merge($row, [
                $registration->transport === 'sopstveni_prevoz' ? 'Sopstveni' : 'Naš',
                $this->csv_number($row_price),
                $this->csv_number($registration->paid),
                $this->csv_number($row_price - $registration->paid),
            ]);
            fputcsv($output, $row, ';', '"', '\\');
        }
        $total_row = array_fill(0, count($header), '');
        $total_row[array_search('Cena', $header, true)] = $this->csv_number($total);
        fputcsv($output, $total_row, ';', '"', '\\');
        fclose($output);
        exit;
    }

    public function export_all_emails() {
        if (!current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_export_all_emails');
        $this->stream_email_export($this->email_export_registrations(), 'est-svi-mejlovi.csv');
    }

    public function export_year_emails() {
        if (!current_user_can('edit_posts')) wp_die('Nemate dozvolu za ovu radnju.');
        $year = absint($_GET['year'] ?? 0);
        if ($year < 2000 || $year > 2100) wp_die('Godina nije ispravna.');
        check_admin_referer('linktema_export_year_emails_' . $year);
        $this->stream_email_export($this->email_export_registrations($year), 'est-mejlovi-' . $year . '.csv');
    }

    private function email_export_registrations($year = null) {
        global $wpdb;
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $query = "SELECT registrations.first_name, registrations.last_name, registrations.email FROM {$registrations} AS registrations INNER JOIN {$calculations} AS calculations ON calculations.id = registrations.calculation_id WHERE registrations.email <> ''";
        if ($year) {
            $query .= $wpdb->prepare(' AND calculations.action_date >= %s AND calculations.action_date < %s', $year . '-01-01', ($year + 1) . '-01-01');
        }
        $query .= ' ORDER BY registrations.created_at ASC, registrations.id ASC';

        $emails = [];
        foreach ($wpdb->get_results($query) as $registration) {
            $email = sanitize_email($registration->email);
            if ($email && !isset($emails[strtolower($email)])) {
                $emails[strtolower($email)] = [
                    'first_name' => sanitize_text_field($registration->first_name),
                    'last_name' => sanitize_text_field($registration->last_name),
                    'email' => $email,
                ];
            }
        }
        ksort($emails, SORT_NATURAL | SORT_FLAG_CASE);
        return $emails;
    }

    private function registration_count_for_year($year = null) {
        global $wpdb;
        $registrations = LinkTema_Prijave_Database::registrations_table();
        $calculations = LinkTema_Prijave_Database::calculations_table();
        $query = "SELECT COUNT(registrations.id) FROM {$registrations} AS registrations INNER JOIN {$calculations} AS calculations ON calculations.id = registrations.calculation_id";
        if ($year) $query .= $wpdb->prepare(' WHERE calculations.action_date >= %s AND calculations.action_date < %s', $year . '-01-01', ($year + 1) . '-01-01');
        return (int) $wpdb->get_var($query);
    }

    private function stream_email_export($registrations, $filename) {
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Ime', 'Prezime', 'Email'], ';', '"', '\\');
        foreach ($registrations as $registration) {
            fputcsv($output, [$registration['first_name'], $registration['last_name'], $registration['email']], ';', '"', '\\');
        }
        fclose($output);
        exit;
    }

    private function registration_data($row) {
        if (!is_array($row)) return null;
        $first_name = sanitize_text_field($row['first_name'] ?? '');
        $last_name = sanitize_text_field($row['last_name'] ?? '');
        if ($first_name === '' && $last_name === '') return null;
        $transport = sanitize_key($row['transport'] ?? 'sopstveni_prevoz');
        if (!in_array($transport, ['nas_prevoz', 'sopstveni_prevoz'], true)) $transport = 'sopstveni_prevoz';
        return ['first_name' => $first_name, 'last_name' => $last_name, 'email' => sanitize_email($row['email'] ?? ''), 'phone' => sanitize_text_field($row['phone'] ?? ''), 'height' => sanitize_text_field($row['height'] ?? ''), 'weight' => sanitize_text_field($row['weight'] ?? ''), 'transport' => $transport, 'paid' => $this->money_value($row['paid'] ?? ''), 'risk_is_minor' => !empty($row['is_minor']) ? 1 : 0, 'participant_note' => sanitize_textarea_field($row['participant_note'] ?? '')];
    }

    private function surcharge_passengers($value) {
        $count = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $count === false ? self::DEFAULT_SURCHARGE_PASSENGERS : $count;
    }

    private function transport_breakdown($calculation, $settings, $passengers = 0) {
        $type = $calculation->transport_type ?? 'van';
        if (!isset(self::TRANSPORT_TYPES[$type])) $type = 'van';
        if ($type === 'flight') {
            $per_person = (float) $calculation->flight_ticket_cost + (float) $calculation->flight_extra_cost;
            $cost = $per_person * $passengers;
            $full_price = $cost;
        } else {
            $km = (float) $calculation->estimated_distance;
            $cost = $km / 100 * $settings['van_consumption'] * (float) $calculation->fuel_price + (float) $calculation->toll_cost;
            if ($type === 'rental') $cost += (float) $calculation->van_rental_cost;
            $full_price = $type === 'rental' ? $cost : $km * $settings['van_cost_per_km'];
            $per_person = $full_price / $settings['van_surcharge_passengers'];
        }
        $surcharge = !empty($calculation->transport_surcharge_is_manual)
            ? (float) $calculation->transport_surcharge : round($per_person, 2);
        $revenue = $surcharge * $passengers;
        return [
            'type' => $type, 'cost' => $cost, 'full_price' => $full_price,
            'surcharge' => $surcharge, 'revenue' => $revenue, 'profit' => $revenue - $cost,
        ];
    }

    private function email_settings() {
        $defaults = [
            'notification_email' => '',
            'plan_pdf_email' => '',
            'recipient_name' => '',
            'account_number' => '',
            'exchange_rate' => 118,
            'deposit_amount' => 0,
            'payment_code' => '289',
            'sender_name' => 'Prijava sa sajta',
            'confirmation_text' => 'Hvala za prijavu.',
            'contact_phone' => '',
            'van_passenger_seats' => 7,
            'van_surcharge_passengers' => self::DEFAULT_SURCHARGE_PASSENGERS,
            'van_consumption' => 0,
            'van_cost_per_km' => 0,
        ];
        $settings = wp_parse_args(get_option('linktema_prijave_email_settings', []), $defaults);
        $settings['van_passenger_seats'] = min(self::MAX_VAN_PASSENGERS, max(1, (int) $settings['van_passenger_seats']));
        $settings['van_surcharge_passengers'] = $this->surcharge_passengers($settings['van_surcharge_passengers']);
        return $settings;
    }

    private function guide_email_for_action($post_id) {
        $author_id = (int) get_post_field('post_author', $post_id);
        if (!$author_id) return '';
        $guide_email = get_user_meta($author_id, 'guide_public_email', true);
        if ($guide_email) return sanitize_email($guide_email);
        $user = get_userdata($author_id);
        return $user ? sanitize_email($user->user_email) : '';
    }

    private function ips_qr_for_calculation($calculation, $amount, $settings) {
        $account = preg_replace('/\D/', '', (string) $settings['account_number']);
        $recipient = $this->ips_clean($settings['recipient_name']);
        if (!$account || !$recipient || !$amount || empty($settings['payment_code'])) {
            return ['image' => '', 'error' => 'Za QR unesi primaoca, tekući račun, akontaciju i šifru plaćanja.'];
        }
        $purpose = $this->ips_limit($this->ips_clean('Akontacija ' . get_the_title($calculation->post_id)), 35);
        $payload = implode('|', [
            'K:PR',
            'V:01',
            'C:1',
            'R:' . $account,
            'N:' . $recipient,
            'I:RSD' . number_format((float) $amount, 2, ',', ''),
            'SF:' . preg_replace('/\D/', '', (string) $settings['payment_code']),
            'S:' . $purpose,
        ]);
        $payload = preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $payload);
        $cache_key = 'linktema_ips_qr_' . md5($payload);
        $cached = get_transient($cache_key);
        if (is_array($cached)) return $cached;

        $response = wp_remote_post('https://nbs.rs/QRcode/api/qr/v1/generate/220?lang=sr_RS_Latn', [
            'timeout' => 15,
            'headers' => ['Content-Type' => 'text/plain; charset=utf-8'],
            'body' => $payload,
        ]);
        if (is_wp_error($response)) {
            return ['image' => '', 'error' => 'NBS generator trenutno nije dostupan.'];
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($data['i'])) {
            $details = !empty($data['e']) && is_array($data['e']) ? ' ' . implode(' ', $data['e']) : '';
            return ['image' => '', 'error' => ($data['s']['desc'] ?? 'NBS nije prihvatio podatke za QR.') . $details];
        }
        $result = ['image' => $data['i'], 'error' => ''];
        set_transient($cache_key, $result, DAY_IN_SECONDS);
        return $result;
    }

    private function ips_clean($value) {
        $value = wp_strip_all_tags((string) $value);
        $value = str_replace(['|', "\r", "\n", "–", "—", "−", "„", "“", "”"], [' ', ' ', ' ', '-', '-', '-', '"', '"', '"'], $value);
        $value = remove_accents($value);
        $value = preg_replace('/[^A-Za-z0-9 .,:;()\/+\-]/', ' ', $value);
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }

    private function ips_limit($value, $length) {
        return function_exists('mb_substr') ? mb_substr($value, 0, $length) : substr($value, 0, $length);
    }

    private function money_value($value) { $value = str_replace(',', '.', trim((string) $value)); return is_numeric($value) ? max(0, (float) $value) : 0; }
    private function money_label($value) { return number_format_i18n(max(0, (float) $value), 0); }
    private function csv_number($value) { return number_format(max(0, (float) $value), 2, '.', ','); }

    private function action_price_rsd($post_id) {
        $value = function_exists('get_field') ? get_field('total_cost', $post_id) : get_post_meta($post_id, 'total_cost', true);
        if (!is_scalar($value)) return 0;
        preg_match('/\d+(?:[,.]\d+)?/', (string) $value, $matches);
        $amount = $this->money_value($matches[0] ?? '');
        if (get_post_meta($post_id, '_linktema_total_cost_currency', true) === 'rsd') {
            return $amount;
        }
        $settings = $this->email_settings();
        $exchange_rate = max(0.01, (float) ($settings['exchange_rate'] ?? 118));
        return $this->round_rsd_to_hundred($amount * $exchange_rate);
    }

    /** Zaokruži na stotinu: ostatak 0–74 naniže, 75–99 naviše. */
    private function round_rsd_to_hundred($amount) {
        $amount = max(0, (float) $amount);
        $lower_hundred = floor($amount / 100) * 100;
        return $lower_hundred + (($amount - $lower_hundred) >= 75 ? 100 : 0);
    }

    private function requires_height_weight($post_id) {
        $terms = wp_get_post_terms($post_id, 'category');
        if (is_wp_error($terms)) return false;
        foreach ($terms as $term) {
            $name = strtolower((string) $term->name); $slug = str_replace('-', ' ', strtolower((string) $term->slug));
            if (strpos($name, 'kanjoning') !== false || strpos($slug, 'kanjoning') !== false || strpos($name, 'via ferata') !== false || strpos($slug, 'via ferata') !== false) return true;
        }
        return false;
    }
}
