<?php
defined('ABSPATH') || exit;

final class LinkTema_Plan_PDF {
    public function __construct() {
        add_action('post_submitbox_misc_actions', [$this, 'render_controls'], 20);
        add_action('admin_post_linktema_preview_plan_pdf', [$this, 'preview']);
        add_action('wp_ajax_linktema_send_plan_pdf', [$this, 'send']);
    }

    public function render_controls($post) {
        if ($post->post_type !== 'post' || !current_user_can('edit_post', $post->ID)) return;
        $settings = get_option('linktema_prijave_email_settings', []);
        $nonce = wp_create_nonce('linktema_plan_pdf_' . $post->ID);
        $preview = add_query_arg([
            'action' => 'linktema_preview_plan_pdf',
            'post_id' => $post->ID,
            '_wpnonce' => $nonce,
        ], admin_url('admin-post.php'));
        ?>
        <div class="misc-pub-section" id="linktema-plan-pdf">
            <strong>Slanje plana mejlom</strong>
            <?php if ($post->post_status === 'auto-draft') : ?>
                <p class="description">Prvo sačuvaj nacrt plana.</p>
            <?php else : ?>
                <p class="description">Šalje se poslednja sačuvana verzija posta.</p>
                <p>
                    <label for="linktema-plan-recipient">Mejl primaoca</label>
                    <input class="widefat" id="linktema-plan-recipient" inputmode="email" autocomplete="off"
                        value="<?php echo esc_attr($settings['plan_pdf_email'] ?? ''); ?>">
                </p>
                <a class="button" href="<?php echo esc_url($preview); ?>" target="_blank" rel="noopener">Pregled PDF-a</a>
                <button type="button" class="button button-primary" id="linktema-send-plan-pdf"
                    data-post="<?php echo esc_attr($post->ID); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">Pošalji PDF</button>
                <p class="description" role="status" aria-live="polite"></p>
                <script>
                (function () {
                    const button = document.getElementById('linktema-send-plan-pdf');
                    const email = document.getElementById('linktema-plan-recipient');
                    const status = button.parentElement.querySelector('[role="status"]');
                    button.addEventListener('click', async function () {
                        const recipient = email.value.trim();
                        if (!recipient) {
                            status.textContent = 'Unesi mejl primaoca.';
                            email.focus();
                            return;
                        }
                        button.disabled = true;
                        status.textContent = 'Pripremam i šaljem PDF…';
                        try {
                            const response = await fetch(ajaxurl, {
                                method: 'POST',
                                body: new URLSearchParams({
                                    action: 'linktema_send_plan_pdf',
                                    post_id: button.dataset.post,
                                    _wpnonce: button.dataset.nonce,
                                    recipient: recipient
                                })
                            });
                            const result = await response.json();
                            status.textContent = result.data || 'Osveži stranicu i pokušaj ponovo.';
                        } catch (error) {
                            status.textContent = 'Slanje nije potvrđeno. Proveri evidenciju mejlova.';
                        } finally {
                            button.disabled = false;
                        }
                    });
                }());
                </script>
            <?php endif; ?>
        </div>
        <?php
    }

    private function checked_post($id) {
        $post = get_post(absint($id));
        if (!$id || !$post || $post->post_type !== 'post' || in_array($post->post_status, ['auto-draft', 'trash'], true)
            || !current_user_can('edit_post', $post->ID)) {
            wp_die('Plan nije dostupan.', '', ['response' => 403]);
        }
        check_admin_referer('linktema_plan_pdf_' . $post->ID);
        return $post;
    }

    private function filename($post) {
        return sanitize_file_name('Plan-' . mb_strcut($post->post_title, 0, 170, 'UTF-8')) . '.pdf';
    }

    public function preview() {
        $post = $this->checked_post($_GET['post_id'] ?? 0);
        try {
            $pdf = $this->generate($post);
        } catch (Throwable $error) {
            wp_die('PDF plana nije moguće napraviti. Proveri šablon, ACF i slike u postu.');
        }
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Plan akcije.pdf"; filename*=UTF-8\'\'' . rawurlencode($this->filename($post)));
        echo $pdf;
        exit;
    }

    public function send() {
        $post = $this->checked_post($_POST['post_id'] ?? 0);
        $recipient = trim((string) wp_unslash($_POST['recipient'] ?? ''));
        if (!is_email($recipient)) wp_send_json_error('Unesi važeću mejl adresu.', 400);

        try {
            $pdf = $this->generate($post);
        } catch (Throwable $error) {
            wp_send_json_error('PDF plana nije moguće napraviti. Proveri pregled PDF-a.', 500);
        }
        try {
            $sent = $this->mail_pdf($post, $recipient, $pdf);
        } catch (Throwable $error) {
            $sent = false;
        }
        if (!$sent) wp_send_json_error('Slanje PDF-a nije uspelo. Proveri podešavanja mejla.', 500);
        wp_send_json_success('Plan je poslat na ' . $recipient . '.');
    }

    private function mail_pdf($post, $recipient, $pdf) {
        $dir = get_temp_dir() . 'est-' . bin2hex(random_bytes(16));
        if (!mkdir($dir, 0700)) return false;
        $file = $dir . '/' . $this->filename($post);
        try {
            if (file_put_contents($file, $pdf) !== strlen($pdf)) return false;
            $title = wp_strip_all_tags(html_entity_decode($post->post_title, ENT_QUOTES, 'UTF-8'), true);
            $body = "Pozdrav,\n\nu prilogu je plan akcije: " . $title . ".\n\nVedro!\nExtreme Summit Team";
            return wp_mail($recipient, 'Plan akcije — ' . $title, $body, [], [$file]);
        } finally {
            if (is_file($file)) unlink($file);
            rmdir($dir);
        }
    }

    private function generate($plan) {
        $root = dirname(__DIR__);
        $template = locate_template('plan-document.php');
        if (!$template || !function_exists('get_field')) throw new RuntimeException('Missing plan template or ACF.');
        require_once $root . '/lib/dompdf/autoload.inc.php';

        // Render the saved post locally, without fetching the restricted public URL.
        $previous = $GLOBALS['post'] ?? null;
        ob_start();
        try {
            $GLOBALS['post'] = $plan;
            setup_postdata($plan);
            load_template($template, false, ['post_id' => $plan->ID, 'pdf' => true]);
            $content = ob_get_contents();
        } finally {
            ob_end_clean();
            $GLOBALS['post'] = $previous;
            if ($previous) setup_postdata($previous);
        }
        if (trim($content) === '') throw new RuntimeException('Empty plan.');
        $content = $this->embed_images(wp_kses_post($content));
        $css = file_get_contents($root . '/assets/plan-pdf.css');
        if (!$css) throw new RuntimeException('Missing PDF styles.');

        $fonts = $root . '/assets/fonts';
        $cache = get_temp_dir() . 'est-plan-fonts-' . wp_hash($fonts);
        if (!is_dir($cache) && !mkdir($cache, 0700) && !is_dir($cache)) throw new RuntimeException('No font cache.');
        $options = new \Dompdf\Options();
        // Match browser line spacing for the embedded Raleway and Kanit font metrics.
        $options->setFontHeightRatio(0.9);
        $options->setChroot($fonts);
        $options->setFontDir($cache);
        $options->setFontCache($cache);
        $options->setTempDir(get_temp_dir());
        $options->setIsRemoteEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setIsPhpEnabled(false);
        $dompdf = new \Dompdf\Dompdf($options);
        foreach ([['Raleway', 400], ['Raleway', 700], ['Kanit', 700]] as [$family, $weight]) {
            $dompdf->getFontMetrics()->registerFont(
                ['family' => $family, 'style' => 'normal', 'weight' => $weight],
                'file://' . $fonts . '/' . $family . '-' . $weight . '.ttf'
            );
        }
        $options->setAllowedProtocols(['data://']);
        $dompdf->setPaper('A4', 'portrait');
        // Let Dompdf paginate first. Move the single footer and its children down
        // by the remaining space, without changing any text breaks or repeating it.
        $dompdf->setCallbacks([[
            'event' => 'begin_frame',
            'f' => static function ($frame, $canvas) {
                $node = $frame->get_node();
                if (!$node instanceof \DOMElement || $node->getAttribute('class') !== 'tw-doc-footer') return;

                [, $top, , $height] = $frame->get_border_box();
                $space = $canvas->get_height() - $top - $height;
                if ($space > 0) $frame->move(0, $space);
            },
        ]]);
        $dompdf->loadHtml('<!doctype html><html lang="sr"><head><meta charset="UTF-8"><style>' . $css . '</style></head><body>' . $content . '</body></html>', 'UTF-8');
        $dompdf->render();
        $pdf = $dompdf->output();
        if (strncmp($pdf, '%PDF-', 5) !== 0) throw new RuntimeException('Invalid PDF.');
        return $pdf;
    }

    private function embed_images($html) {
        $uploads = wp_get_upload_dir();
        $base = realpath($uploads['basedir']);
        $path = wp_parse_url($uploads['baseurl'], PHP_URL_PATH);
        $images = [];
        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag('img')) {
            $src = (string) $tags->get_attribute('src');
            $file = false;
            if ($src === get_template_directory_uri() . '/assets/logo.png') {
                $file = get_template_directory() . '/assets/logo.png';
            } elseif ($base && $path) {
                // Imported plans may still point to the original site's uploads URL.
                $url_path = rawurldecode((string) wp_parse_url($src, PHP_URL_PATH));
                foreach (array_unique([$path, '/wp-content/uploads']) as $prefix) {
                    $offset = strpos($url_path, $prefix . '/');
                    if ($offset === false) continue;
                    $local = $base . substr($url_path, $offset + strlen($prefix));
                    $file = realpath($local);
                    if (!$file) {
                        // A migrated library may have the original but not the requested thumbnail size.
                        $file = realpath(preg_replace('/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $local));
                    }
                    if (!$file || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0) $file = false;
                    break;
                }
            }
            $tags->remove_attribute('srcset');
            $tags->remove_attribute('sizes');
            if ($tags->has_class('tw-hero-img')) {
                $tags->remove_attribute('width');
                $tags->remove_attribute('height');
            }
            $mime = $file && is_file($file) && is_readable($file) ? wp_get_image_mime($file) : '';
            $bytes = $mime ? file_get_contents($file) : '';
            // Only allow the same default avatar service used by the theme, never arbitrary post URLs.
            if (!$bytes && preg_match('~^https://secure\.gravatar\.com/avatar/[a-f0-9]{32,64}(?:\?|$)~i', $src)) {
                $response = wp_safe_remote_get($src, ['timeout' => 3, 'redirection' => 0, 'limit_response_size' => 1048576]);
                if (wp_remote_retrieve_response_code($response) === 200) {
                    $bytes = wp_remote_retrieve_body($response);
                    $mime = @getimagesizefromstring($bytes)['mime'] ?? '';
                }
            }
            if (!$bytes || !in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                if ($tags->has_class('tw-hero-img')) throw new RuntimeException('Featured image unavailable.');
                $tags->set_attribute('style', 'display:none');
                $tags->remove_attribute('src');
                continue;
            }
            // WP rejects data: URLs in src. Substitute only our own verified images after escaping.
            $key = '/est-image-' . bin2hex(random_bytes(12)) . '.img';
            $images[$key] = 'data:' . $mime . ';base64,' . base64_encode($bytes);
            $tags->set_attribute('src', $key);
        }
        return strtr($tags->get_updated_html(), $images);
    }
}
