<?php
/**
 * Plugin Name: LinkTema Plan Migration
 * Description: Jednokratni prenos planova akcija između lokalne i produkcione WordPress instalacije.
 * Version: 0.1.0
 * Author: LinkTema
 */

defined('ABSPATH') || exit;

final class LinkTema_Plan_Migration {
    const TRANSIENT_PREFIX = 'linktema_plan_migration_bundle_';

    public function __construct() {
        add_action('admin_menu', [$this, 'register_page']);
        add_action('admin_post_linktema_export_plans', [$this, 'export_plans']);
        add_action('admin_post_linktema_preview_plan_import', [$this, 'preview_import']);
        add_action('admin_post_linktema_import_missing_plans', [$this, 'import_missing_plans']);
    }

    public function register_page() {
        add_management_page('Plan migration', 'Plan migration', 'manage_options', 'linktema-plan-migration', [$this, 'render_page']);
    }

    public function render_page() {
        if (!current_user_can('manage_options')) wp_die('Nemate dozvolu za pristup ovoj stranici.');
        $bundle = $this->bundle_for_current_user();
        $preview = $bundle ? $this->preview_data($bundle) : null;
        $notice = sanitize_key($_GET['linktema_migration_notice'] ?? '');
        ?>
        <div class="wrap">
            <h1>Plan migration</h1>
            <p>Alat služi samo za prenos planova sa lokalnog sajta na produkciju. Ne prenosi kalkulacije, prijave ili mejlove.</p>

            <?php if ($notice === 'imported') : ?>
                <div class="notice notice-success is-dismissible"><p>Import je završen. Dodato planova: <?php echo esc_html(absint($_GET['imported'] ?? 0)); ?>. Preskočeno postojećih: <?php echo esc_html(absint($_GET['skipped'] ?? 0)); ?>.</p></div>
            <?php elseif ($notice === 'invalid') : ?>
                <div class="notice notice-error"><p>Fajl nije važeći LinkTema migration ZIP.</p></div>
            <?php elseif ($notice === 'upload-failed') : ?>
                <div class="notice notice-error"><p>Upload fajla nije uspeo.</p></div>
            <?php elseif ($notice === 'zip-unavailable') : ?>
                <div class="notice notice-error"><p>PHP ZipArchive nije dostupan na ovom serveru.</p></div>
            <?php endif; ?>

            <hr>
            <h2>1. Lokalni sajt — export</h2>
            <p>Preuzima ZIP sa svim WordPress planovima, ACF/meta poljima, kategorijama, izabranim vodičima i featured slikama.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="linktema_export_plans">
                <?php wp_nonce_field('linktema_export_plans'); ?>
                <?php submit_button('Export plans ZIP', 'primary', 'submit', false); ?>
            </form>

            <hr>
            <h2>2. Produkcija — učitaj ZIP</h2>
            <p>Prvo se prikazuje pregled. Post sa istim slugom se preskače i ne menja.</p>
            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="linktema_preview_plan_import">
                <?php wp_nonce_field('linktema_preview_plan_import'); ?>
                <input type="file" name="linktema_plan_bundle" accept=".zip,application/zip" required>
                <?php submit_button('Pregledaj import', 'secondary', 'submit', false); ?>
            </form>

            <?php if ($preview) : ?>
                <hr>
                <h2>3. Pregled importa</h2>
                <p><strong>Dodaje se:</strong> <?php echo esc_html($preview['create_count']); ?> &nbsp; | &nbsp; <strong>Preskače se:</strong> <?php echo esc_html($preview['skip_count']); ?> (post sa istim slugom već postoji).</p>
                <table class="widefat striped" style="max-width:900px">
                    <thead><tr><th>Plan</th><th>Slug</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($preview['rows'] as $row) : ?>
                        <tr><td><?php echo esc_html($row['title']); ?></td><td><code><?php echo esc_html($row['slug']); ?></code></td><td><?php echo $row['exists'] ? 'Preskoči — već postoji' : 'Dodaj'; ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:18px">
                    <input type="hidden" name="action" value="linktema_import_missing_plans">
                    <?php wp_nonce_field('linktema_import_missing_plans'); ?>
                    <?php submit_button('Importuj samo nedostajuće planove', 'primary', 'submit', false); ?>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    public function export_plans() {
        if (!current_user_can('manage_options')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_export_plans');
        if (!class_exists('ZipArchive')) wp_die('PHP ZipArchive nije dostupan na ovom serveru.');

        $post_ids = get_posts([
            'post_type'      => 'post',
            'post_status'    => ['publish', 'future', 'draft', 'pending', 'private', 'archived'],
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ]);
        $bundle = [
            'format' => 'linktema-plan-migration',
            'version' => 1,
            'created_at' => current_time('mysql'),
            'posts' => [],
        ];
        $zip_path = wp_tempnam('linktema-plans.zip');
        $zip = new ZipArchive();
        if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) wp_die('ZIP fajl nije moguće napraviti.');

        foreach ($post_ids as $post_id) {
            $post = get_post($post_id);
            if (!$post instanceof WP_Post) continue;
            $record = $this->export_post_record($post);
            $thumbnail_id = get_post_thumbnail_id($post_id);
            if ($thumbnail_id) {
                $file_path = get_attached_file($thumbnail_id);
                if ($file_path && is_readable($file_path)) {
                    $archive_path = 'featured/' . $post_id . '-' . sanitize_file_name(basename($file_path));
                    if ($zip->addFile($file_path, $archive_path)) {
                        $record['featured_image'] = [
                            'archive_path' => $archive_path,
                            'name' => basename($file_path),
                        ];
                    }
                }
            }
            $bundle['posts'][] = $record;
        }

        $zip->addFromString('plans.json', wp_json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->close();

        nocache_headers();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename=linktema-plans-' . wp_date('Y-m-d-His') . '.zip');
        header('Content-Length: ' . filesize($zip_path));
        readfile($zip_path);
        @unlink($zip_path);
        exit;
    }

    public function preview_import() {
        if (!current_user_can('manage_options')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_preview_plan_import');
        if (!class_exists('ZipArchive')) {
            $this->redirect('zip-unavailable');
        }
        if (empty($_FILES['linktema_plan_bundle']['tmp_name'])) $this->redirect('upload-failed');
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $upload = wp_handle_upload($_FILES['linktema_plan_bundle'], ['test_form' => false, 'mimes' => ['zip' => 'application/zip']]);
        if (!empty($upload['error']) || empty($upload['file'])) $this->redirect('upload-failed');

        $bundle = $this->read_bundle($upload['file']);
        if (!$bundle) {
            @unlink($upload['file']);
            $this->redirect('invalid');
        }

        $old = $this->bundle_for_current_user();
        if ($old && !empty($old['path']) && $old['path'] !== $upload['file']) @unlink($old['path']);
        set_transient(self::TRANSIENT_PREFIX . get_current_user_id(), ['path' => $upload['file'], 'bundle' => $bundle], HOUR_IN_SECONDS);
        wp_safe_redirect(add_query_arg(['page' => 'linktema-plan-migration', 'migration_preview' => 1], admin_url('tools.php')));
        exit;
    }

    public function import_missing_plans() {
        if (!current_user_can('manage_options')) wp_die('Nemate dozvolu za ovu radnju.');
        check_admin_referer('linktema_import_missing_plans');
        $stored = $this->bundle_for_current_user();
        if (!$stored || empty($stored['path']) || !is_readable($stored['path'])) $this->redirect('invalid');
        $bundle = $this->read_bundle($stored['path']);
        if (!$bundle) $this->redirect('invalid');

        $zip = new ZipArchive();
        if ($zip->open($stored['path']) !== true) $this->redirect('invalid');
        $created = 0;
        $skipped = 0;
        foreach ($bundle['posts'] as $record) {
            $slug = sanitize_title($record['post_name'] ?? $record['post_title'] ?? '');
            if ($slug === '' || $this->post_exists_with_slug($slug)) {
                $skipped++;
                continue;
            }
            $post_id = $this->import_post_record($record, $zip);
            if (is_wp_error($post_id) || !$post_id) continue;
            $created++;
        }
        $zip->close();
        @unlink($stored['path']);
        delete_transient(self::TRANSIENT_PREFIX . get_current_user_id());
        wp_safe_redirect(add_query_arg([
            'page' => 'linktema-plan-migration',
            'linktema_migration_notice' => 'imported',
            'imported' => $created,
            'skipped' => $skipped,
        ], admin_url('tools.php')));
        exit;
    }

    private function export_post_record(WP_Post $post) {
        $author = get_userdata($post->post_author);
        $terms = wp_get_post_terms($post->ID, 'category', ['fields' => 'all']);
        $categories = [];
        if (!is_wp_error($terms)) {
            foreach ($terms as $term) $categories[] = ['name' => $term->name, 'slug' => $term->slug];
        }
        $guide_logins = [];
        $guide_ids = get_post_meta($post->ID, '_linktema_plan_guide_ids', true);
        foreach (is_array($guide_ids) ? $guide_ids : [] as $guide_id) {
            $guide = get_userdata($guide_id);
            if ($guide instanceof WP_User) $guide_logins[] = ['login' => $guide->user_login, 'email' => $guide->user_email];
        }
        return [
            'post_title' => $post->post_title,
            'post_content' => $post->post_content,
            'post_excerpt' => $post->post_excerpt,
            'post_name' => $post->post_name,
            'post_status' => $post->post_status,
            'post_date' => $post->post_date,
            'author' => $author instanceof WP_User ? ['login' => $author->user_login, 'email' => $author->user_email] : null,
            'categories' => $categories,
            'meta' => $this->export_meta($post->ID),
            'guides' => $guide_logins,
        ];
    }

    private function export_meta($post_id) {
        $skip = ['_edit_lock', '_edit_last', '_thumbnail_id', '_wp_old_slug', '_linktema_plan_guide_ids', '_linktema_calculation_deleted'];
        $meta = get_post_meta($post_id);
        foreach ($skip as $key) unset($meta[$key]);
        return $meta;
    }

    private function import_post_record($record, ZipArchive $zip) {
        $status = sanitize_key($record['post_status'] ?? 'draft');
        $valid_statuses = ['publish', 'future', 'draft', 'pending', 'private', 'archived'];
        if (!in_array($status, $valid_statuses, true)) $status = 'draft';
        $author_id = $this->user_id_from_export($record['author'] ?? null) ?: get_current_user_id();
        $post_id = wp_insert_post([
            'post_type' => 'post',
            'post_status' => $status,
            'post_title' => sanitize_text_field($record['post_title'] ?? ''),
            'post_content' => wp_kses_post($record['post_content'] ?? ''),
            'post_excerpt' => sanitize_textarea_field($record['post_excerpt'] ?? ''),
            'post_name' => sanitize_title($record['post_name'] ?? $record['post_title'] ?? ''),
            'post_date' => sanitize_text_field($record['post_date'] ?? current_time('mysql')),
            'post_author' => $author_id,
        ], true);
        if (is_wp_error($post_id)) return $post_id;

        $this->import_meta($post_id, $record['meta'] ?? []);
        $this->import_categories($post_id, $record['categories'] ?? []);
        $this->import_guides($post_id, $record['guides'] ?? [], $author_id);
        $this->import_featured_image($post_id, $record['featured_image'] ?? null, $zip);
        return $post_id;
    }

    private function import_meta($post_id, $meta) {
        if (!is_array($meta)) return;
        foreach ($meta as $key => $values) {
            $key = sanitize_key($key);
            if ($key === '') continue;
            delete_post_meta($post_id, $key);
            foreach ((array) $values as $value) add_post_meta($post_id, $key, $value);
        }
    }

    private function import_categories($post_id, $categories) {
        $term_ids = [];
        foreach ((array) $categories as $category) {
            $slug = sanitize_title($category['slug'] ?? $category['name'] ?? '');
            if ($slug === '') continue;
            $term = get_term_by('slug', $slug, 'category');
            if (!$term) {
                $new_term = wp_insert_term(sanitize_text_field($category['name'] ?? $slug), 'category', ['slug' => $slug]);
                if (!is_wp_error($new_term)) $term_ids[] = (int) $new_term['term_id'];
            } else {
                $term_ids[] = (int) $term->term_id;
            }
        }
        if ($term_ids) wp_set_post_terms($post_id, array_values(array_unique($term_ids)), 'category', false);
    }

    private function import_guides($post_id, $guides, $author_id) {
        $guide_ids = [];
        foreach ((array) $guides as $guide) {
            $user_id = $this->user_id_from_export($guide);
            if ($user_id) $guide_ids[] = $user_id;
        }
        if ($author_id) {
            $guide_ids = array_values(array_diff($guide_ids, [$author_id]));
            array_unshift($guide_ids, $author_id);
        }
        if ($guide_ids) update_post_meta($post_id, '_linktema_plan_guide_ids', array_values(array_unique($guide_ids)));
    }

    private function import_featured_image($post_id, $image, ZipArchive $zip) {
        if (!is_array($image) || empty($image['archive_path'])) return;
        $stream = $zip->getStream($image['archive_path']);
        if (!$stream) return;
        $tmp_name = wp_tempnam(sanitize_file_name($image['name'] ?? 'featured-image'));
        $tmp = fopen($tmp_name, 'wb');
        stream_copy_to_stream($stream, $tmp);
        fclose($tmp);
        fclose($stream);
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachment_id = media_handle_sideload(['name' => sanitize_file_name($image['name'] ?? 'featured-image'), 'tmp_name' => $tmp_name], $post_id);
        if (!is_wp_error($attachment_id)) set_post_thumbnail($post_id, $attachment_id);
    }

    private function user_id_from_export($user) {
        if (!is_array($user)) return 0;
        $wp_user = !empty($user['login']) ? get_user_by('login', sanitize_user($user['login'])) : false;
        if (!$wp_user && !empty($user['email'])) $wp_user = get_user_by('email', sanitize_email($user['email']));
        return $wp_user instanceof WP_User ? (int) $wp_user->ID : 0;
    }

    private function post_exists_with_slug($slug) {
        $matches = get_posts([
            'post_type' => 'post',
            'post_status' => ['publish', 'future', 'draft', 'pending', 'private', 'archived', 'trash'],
            'name' => $slug,
            'posts_per_page' => 1,
            'fields' => 'ids',
        ]);
        return !empty($matches);
    }

    private function read_bundle($path) {
        if (!class_exists('ZipArchive') || !is_readable($path)) return null;
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) return null;
        $json = $zip->getFromName('plans.json');
        $zip->close();
        $bundle = $json ? json_decode($json, true) : null;
        if (!is_array($bundle) || ($bundle['format'] ?? '') !== 'linktema-plan-migration' || !is_array($bundle['posts'] ?? null)) return null;
        return $bundle;
    }

    private function bundle_for_current_user() {
        $stored = get_transient(self::TRANSIENT_PREFIX . get_current_user_id());
        return is_array($stored) ? $stored : null;
    }

    private function preview_data($stored) {
        $rows = [];
        $create_count = 0;
        $skip_count = 0;
        foreach (($stored['bundle']['posts'] ?? []) as $record) {
            $slug = sanitize_title($record['post_name'] ?? $record['post_title'] ?? '');
            $exists = $slug === '' || $this->post_exists_with_slug($slug);
            $rows[] = ['title' => (string) ($record['post_title'] ?? ''), 'slug' => $slug, 'exists' => $exists];
            $exists ? $skip_count++ : $create_count++;
        }
        return compact('rows', 'create_count', 'skip_count');
    }

    private function redirect($notice) {
        wp_safe_redirect(add_query_arg(['page' => 'linktema-plan-migration', 'linktema_migration_notice' => $notice], admin_url('tools.php')));
        exit;
    }
}

new LinkTema_Plan_Migration();
