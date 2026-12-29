<?php
function linktema_enqueue_styles() {
  $css_file = get_stylesheet_directory() . '/style.css';
  $ver = file_exists($css_file) ? filemtime($css_file) : '1.0';
  wp_enqueue_style('linktema-style', get_stylesheet_uri(), [], $ver);
}
add_action('wp_enqueue_scripts', 'linktema_enqueue_styles');

/**
 * Detaljan plan akcije nije javno dostupan. Urednik ga i dalje može otvoriti
 * iz admina radi štampe/PDF-a, dok se posetioci vraćaju na javni spisak.
 */
function linktema_restrict_public_action_plan() {
    if (is_admin() || !is_singular('post')) {
        return;
    }

    $post_id = get_queried_object_id();
    if ($post_id && current_user_can('edit_post', $post_id)) {
        return;
    }

    wp_safe_redirect(home_url('/'), 302);
    exit;
}
add_action('template_redirect', 'linktema_restrict_public_action_plan', 0);
/* ===============================
   DODATNA POLJA ZA VODIČE (USER)
================================= */

// Prikaz polja u user profilu
function tw_extra_user_fields($user) { ?>
    <h3>Podaci vodiča</h3>
    <table class="form-table">

        <tr>
            <th><label for="guide_title">Titula</label></th>
            <td>
                <input type="text" name="guide_title" id="guide_title"
                       value="<?php echo esc_attr(get_user_meta($user->ID, 'guide_title', true)); ?>"
                       class="regular-text" />
            </td>
        </tr>
        <tr>
          <th><label for="guide_public_email">Javni email</label></th>
          <td>
            <input type="email" name="guide_public_email" id="guide_public_email"
                   value="<?php echo esc_attr(get_user_meta($user->ID, 'guide_public_email', true)); ?>"
                   class="regular-text" />
            <p class="description">
              Ovaj email će se prikazivati na sajtu (nije login email).
            </p>
          </td>
        </tr>

        <tr>
            <th><label for="guide_phone">Telefon</label></th>
            <td>
                <input type="text" name="guide_phone" id="guide_phone"
                       value="<?php echo esc_attr(get_user_meta($user->ID, 'guide_phone', true)); ?>"
                       class="regular-text" />
            </td>
        </tr>
        <tr>
            <th><label for="guide_membership_number">Matični broj vodiča</label></th>
            <td>
                <input type="text" name="guide_membership_number" id="guide_membership_number"
                       value="<?php echo esc_attr(get_user_meta($user->ID, 'guide_membership_number', true)); ?>"
                       class="regular-text" placeholder="npr. MB642" />
                <p class="description">Prikazuje se na izveštaju sa akcije.</p>
            </td>
        </tr>

        <tr>
            <th><label for="guide_photo">URL slike</label></th>
            <td>
                <input type="text" name="guide_photo" id="guide_photo"
                       value="<?php echo esc_attr(get_user_meta($user->ID, 'guide_photo', true)); ?>"
                       class="regular-text" />
                <p class="description">
                    Zalepi URL slike iz Media Library (klik na sliku → Copy URL).
                </p>
            </td>
        </tr>
        <tr>
            <th><label for="guide_show_on_frontend">Početna strana</label></th>
            <td>
                <label>
                    <input type="checkbox" name="guide_show_on_frontend" id="guide_show_on_frontend" value="1"
                        <?php checked(get_user_meta($user->ID, 'guide_show_on_frontend', true) !== '0'); ?> />
                    Prikaži ovog vodiča na početnoj strani
                </label>
            </td>
        </tr>
        <tr>
            <th><label for="guide_bio">Biographical info</label></th>
            <td>
                <textarea name="guide_bio" id="guide_bio" class="large-text" rows="3"><?php echo esc_textarea(get_user_meta($user->ID, 'guide_bio', true)); ?></textarea>
            </td>
        </tr>
    </table>
<?php }

add_action('show_user_profile', 'tw_extra_user_fields');
add_action('edit_user_profile', 'tw_extra_user_fields');


// Snimanje polja
function tw_save_extra_user_fields($user_id) {

    if (!current_user_can('edit_user', $user_id)) {
        return false;
    }
    if (isset($_POST['guide_public_email']))
  		update_user_meta($user_id, 'guide_public_email', sanitize_email($_POST['guide_public_email']));

    if (isset($_POST['guide_title']))
        update_user_meta($user_id, 'guide_title', sanitize_text_field($_POST['guide_title']));

    if (isset($_POST['guide_phone']))
        update_user_meta($user_id, 'guide_phone', sanitize_text_field($_POST['guide_phone']));

    if (isset($_POST['guide_membership_number']))
        update_user_meta($user_id, 'guide_membership_number', sanitize_text_field($_POST['guide_membership_number']));

    if (isset($_POST['guide_photo']))
        update_user_meta($user_id, 'guide_photo', esc_url_raw($_POST['guide_photo']));

    update_user_meta($user_id, 'guide_show_on_frontend', isset($_POST['guide_show_on_frontend']) ? '1' : '0');

    if (isset($_POST['guide_bio']))
        update_user_meta($user_id, 'guide_bio', sanitize_textarea_field($_POST['guide_bio']));

}

// Safe post meta getter (radi i za ACF jer ACF čuva u post_meta)
if (!function_exists('tw_meta')) {
  function tw_meta($post_id, $key) {
    $v = get_post_meta($post_id, $key, true);
    if (is_string($v)) return trim($v);
    return ($v === null || $v === false) ? '' : $v;
  }
}

/** Novi nacrti i uvezeni planovi ne moraju još imati ACF referencu za kontakt kluba. */
function linktema_plan_contact_data($post_id) {
    $saved = get_field('contact_data', $post_id);
    if (is_string($saved) && trim($saved) !== '') return $saved;

    foreach (acf_get_field_groups(['post_id' => $post_id]) as $group) {
        foreach (acf_get_fields($group) ?: [] as $field) {
            if ($field['name'] === 'contact_data') {
                return (string) ($field['default_value'] ?? '');
            }
        }
    }
    return '';
}

/** Datum akcije iz novih ACF Date Picker polja, uz hero_date rezervu za stare akcije. */
function linktema_action_date_object($post_id, $field_name) {
    $value = function_exists('get_field') ? get_field($field_name, $post_id, false) : get_post_meta($post_id, $field_name, true);
    if (!is_scalar($value)) return null;
    $value = trim((string) $value);
    if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $matches)) {
        return DateTimeImmutable::createFromFormat('!Ymd', $value) ?: null;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value)) {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null;
    }
    return null;
}

function linktema_action_dates_label($post_id) {
    $start = linktema_action_date_object($post_id, 'action_date');
    $end = linktema_action_date_object($post_id, 'action_end_date');
    if (!$start) return tw_meta($post_id, 'hero_date');
    if (!$end || $start->format('Ymd') === $end->format('Ymd')) return $start->format('d.m.Y');
    if ($start->format('Y-m') === $end->format('Y-m')) return $start->format('d') . '-' . $end->format('d.m.Y');
    if ($start->format('Y') === $end->format('Y')) return $start->format('d.m') . '-' . $end->format('d.m.Y');
    return $start->format('d.m.Y') . '-' . $end->format('d.m.Y');
}

/** Prikaži početni datum akcije direktno u WordPress listi postova. */
function linktema_add_action_date_admin_column($columns) {
    $updated = [];
    foreach ($columns as $key => $label) {
        $updated[$key] = $label;
        if ($key === 'title') $updated['linktema_action_date'] = 'Datum održavanja';
    }
    return $updated;
}
add_filter('manage_post_posts_columns', 'linktema_add_action_date_admin_column');

function linktema_render_action_date_admin_column($column, $post_id) {
    if ($column !== 'linktema_action_date') return;
    $date = linktema_action_date_object($post_id, 'action_date');
    if ($date) {
        echo esc_html($date->format('d.m.Y'));
        return;
    }
    // Rezerva za starije akcije koje još koriste tekstualni hero_date.
    echo esc_html(tw_meta($post_id, 'hero_date') ?: '—');
}
add_action('manage_post_posts_custom_column', 'linktema_render_action_date_admin_column', 10, 2);

/** Godina plana je godina prve naredne akcije, i dok je ona još u pripremi. */
function linktema_front_plan_year() {
    $today = (int) wp_date('Ymd');
    $post_ids = get_posts([
        'post_type'      => 'post',
        'post_status'    => ['publish', 'future', 'draft', 'pending', 'private'],
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_key'       => 'action_date',
        'meta_value'     => $today,
        'meta_compare'   => '>=',
        'orderby'        => 'meta_value_num',
        'order'          => 'ASC',
    ]);

    if ($post_ids) {
        $date = linktema_action_date_object((int) $post_ids[0], 'action_date');
        if ($date) return $date->format('Y');
    }

    return wp_date('Y');
}

add_action('personal_options_update', 'tw_save_extra_user_fields');
add_action('edit_user_profile_update', 'tw_save_extra_user_fields');

add_theme_support('title-tag');
add_theme_support('post-thumbnails');

/** Upitnik uz stari datum, sa objašnjenjem na hover. */
function linktema_hero_date_help_icon() {
    ?>
    <style>
      .linktema-acf-help { position:relative; display:inline-flex; align-items:center; justify-content:center; width:16px; height:16px; margin-left:5px; border-radius:50%; background:#2271b1; color:#fff; cursor:help; font-size:11px; font-weight:700; line-height:1; vertical-align:middle; }
      .linktema-acf-help::after { position:absolute; z-index:100; bottom:calc(100% + 7px); left:50%; width:260px; padding:8px 10px; border-radius:4px; background:#1d2327; color:#fff; content:attr(data-tooltip); font-size:12px; font-weight:400; line-height:1.35; opacity:0; pointer-events:none; transform:translate(-50%, 4px); transition:opacity .15s ease, transform .15s ease; visibility:hidden; }
      .linktema-acf-help:hover::after { opacity:1; transform:translate(-50%, 0); visibility:visible; }
    </style>
    <script>
      jQuery(function ($) {
        function addHeroDateHelp() {
          $('.acf-field[data-name="hero_date"] > .acf-label label').each(function () {
            if ($(this).find('.linktema-acf-help').length) return;
            $('<span class="linktema-acf-help" data-tooltip="Ovo je tekst za prikaz na sajtu (npr. 02–04.10). Za statistiku i izveštaj koriste se Datum održavanja i Datum završetka.">?</span>').appendTo(this);
          });
        }
        addHeroDateHelp();
        if (window.acf) acf.addAction('append', addHeroDateHelp);
      });
    </script>
    <?php
}
add_action('acf/input/admin_footer', 'linktema_hero_date_help_icon');

/** Jasnija ACF poruka kada obavezna Planina nije uneta. */
function linktema_validate_mountain_field($valid, $value) {
    $is_empty = is_array($value) ? empty($value) : trim((string) $value) === '';
    if ($is_empty) {
        return 'Planina je obavezna jer se koristi za izveštaj sa akcije i statistiku.';
    }
    return $valid;
}
add_filter('acf/validate_value/name=mountain', 'linktema_validate_mountain_field', 20, 2);

/** Osnovna cena akcije se unosi bez doplate za naš prevoz. */
function linktema_label_total_cost_as_base_price($field) {
    $field['label'] = 'Ukupni troškovi';
    $field['instructions'] = 'Osnovna cena akcije za učesnika sa sopstvenim prevozom. Valutu izaberi iznad; doplata za naš prevoz unosi se u Kalkulacijama.';
    return $field;
}
add_filter('acf/load_field/name=total_cost', 'linktema_label_total_cost_as_base_price');

/** Postavlja jedinicu uz ACF input prema odabranoj valuti. */
function linktema_total_cost_currency_suffix($field) {
    global $post;
    $post_id = $post instanceof WP_Post ? (int) $post->ID : 0;
    $currency = $post_id ? get_post_meta($post_id, '_linktema_total_cost_currency', true) : '';
    $field['append'] = $currency === 'rsd' ? 'RSD' : 'EUR';
    return $field;
}
add_filter('acf/prepare_field/name=total_cost', 'linktema_total_cost_currency_suffix');

/** Prikazuje izbor valute neposredno iznad ACF polja Cena bez prevoza. */
function linktema_render_total_cost_currency_choice($field) {
    global $post;
    $post_id = $post instanceof WP_Post ? (int) $post->ID : 0;
    $currency = $post_id ? get_post_meta($post_id, '_linktema_total_cost_currency', true) : '';
    $currency = $currency === 'rsd' ? 'rsd' : 'eur';
    $plugin_settings = get_option('linktema_prijave_email_settings', []);
    $exchange_rate = !empty($plugin_settings['exchange_rate']) ? (float) $plugin_settings['exchange_rate'] : 118;
    ?>
    <div class="linktema-total-cost-currency" style="margin:0 0 12px;" data-exchange-rate="<?php echo esc_attr($exchange_rate); ?>" data-current-currency="<?php echo esc_attr($currency); ?>">
        <strong>Valuta iskazane cene</strong>
        <span class="description" title="EUR se preračunava po kursu iz Podešavanja. RSD ostaje nepromenjen.">?</span><br>
        <label style="margin-right:14px;"><input type="radio" name="linktema_total_cost_currency" value="eur" <?php checked($currency, 'eur'); ?>> EUR</label>
        <label><input type="radio" name="linktema_total_cost_currency" value="rsd" <?php checked($currency, 'rsd'); ?>> RSD</label>
    </div>
    <script>
    (function () {
        function updateTotalCostSuffix(field) {
            if (!field) return;
            var selected = field.querySelector('input[name="linktema_total_cost_currency"]:checked');
            var suffix = field.querySelector('.acf-input-append, .linktema-total-cost-suffix');
            var input = field.querySelector('input[name^="acf["]');
            if (!suffix && input) {
                suffix = document.createElement('span');
                suffix.className = 'linktema-total-cost-suffix';
                suffix.style.cssText = 'display:inline-block;margin-left:7px;color:#50575e;font-weight:600;vertical-align:middle;';
                var inputWrap = input.closest('.acf-input-wrap');
                (inputWrap || input).insertAdjacentElement('afterend', suffix);
            }
            if (suffix) suffix.textContent = selected && selected.value === 'rsd' ? 'RSD' : 'EUR';
        }

        function roundRsdToHundred(amount) {
            var lowerHundred = Math.floor(amount / 100) * 100;
            return lowerHundred + (amount - lowerHundred >= 75 ? 100 : 0);
        }

        function readAmount(value, currency) {
            var raw = String(value || '').trim();
            if (!raw) return null;
            if (currency === 'rsd') {
                raw = raw.replace(/[^0-9-]/g, '');
            } else {
                raw = raw.replace(/\s/g, '').replace(',', '.').replace(/[^0-9.-]/g, '');
            }
            var amount = Number(raw);
            return Number.isFinite(amount) ? amount : null;
        }

        function formatEur(amount) {
            return amount.toFixed(2).replace(/\.00$/, '');
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.linktema-total-cost-currency').forEach(function (choice) {
                updateTotalCostSuffix(choice.closest('.acf-field'));
            });
        });
        document.addEventListener('change', function (event) {
            if (!event.target.matches('input[name="linktema_total_cost_currency"]')) return;
            var field = event.target.closest('.acf-field');
            var choice = field ? field.querySelector('.linktema-total-cost-currency') : null;
            var input = field ? field.querySelector('input[name^="acf["]') : null;
            var previousCurrency = choice ? choice.dataset.currentCurrency : 'eur';
            var nextCurrency = event.target.value;
            var exchangeRate = choice ? Number(choice.dataset.exchangeRate || 118) : 118;
            var amount = input ? readAmount(input.value, previousCurrency) : null;

            if (input && amount !== null && previousCurrency !== nextCurrency && exchangeRate > 0) {
                input.value = nextCurrency === 'rsd'
                    ? roundRsdToHundred(amount * exchangeRate)
                    : formatEur(amount / exchangeRate);
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (choice) choice.dataset.currentCurrency = nextCurrency;
            updateTotalCostSuffix(field);
        });
    }());
    </script>
    <?php
}
add_action('acf/render_field/name=total_cost', 'linktema_render_total_cost_currency_choice', 5);

function linktema_save_total_cost_currency($post_id) {
    if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return;
    if (!current_user_can('edit_post', $post_id) || !isset($_POST['linktema_total_cost_currency'])) return;
    $currency = sanitize_key(wp_unslash($_POST['linktema_total_cost_currency']));
    update_post_meta($post_id, '_linktema_total_cost_currency', $currency === 'rsd' ? 'rsd' : 'eur');
}
add_action('save_post_post', 'linktema_save_total_cost_currency', 25);

/** Vrati vodiče akcije, sa aktuelnim autorom posta uvek na prvom mestu. */
function linktema_plan_guide_ids($post_id) {
    $post_id = absint($post_id);
    $author_id = $post_id ? (int) get_post_field('post_author', $post_id) : 0;
    $guide_ids = get_post_meta($post_id, '_linktema_plan_guide_ids', true);
    $guide_ids = is_array($guide_ids) ? array_map('absint', $guide_ids) : [];
    $guide_ids = array_values(array_unique(array_filter($guide_ids, static function ($user_id) {
        return $user_id > 0 && get_userdata($user_id) instanceof WP_User;
    })));

    if ($author_id > 0 && get_userdata($author_id) instanceof WP_User) {
        $guide_ids = array_values(array_diff($guide_ids, [$author_id]));
        array_unshift($guide_ids, $author_id);
    }

    return $guide_ids;
}

/**
 * Izbor vodiča koji se prikazuju u planu pojedinačne akcije.
 */
function linktema_add_plan_guides_metabox() {
    add_meta_box(
        'linktema_plan_guides',
        'Vodiči u planu',
        'linktema_render_plan_guides_metabox',
        'post',
        'side',
        'default'
    );
}
add_action('add_meta_boxes_post', 'linktema_add_plan_guides_metabox');

function linktema_render_plan_guides_metabox($post) {
    wp_nonce_field('linktema_save_plan_guides', 'linktema_plan_guides_nonce');
    $selected = linktema_plan_guide_ids($post->ID);
    $users = get_users([
        'orderby' => 'display_name',
        'order'   => 'ASC',
    ]);
    ?>
    <p class="description">Označi vodiče koji treba da se prikažu u planu. Autor posta je uvek prvi vodič.</p>
    <?php foreach ($users as $user) : ?>
        <p><label><input type="checkbox" name="linktema_plan_guide_ids[]" value="<?php echo esc_attr($user->ID); ?>" <?php checked(in_array((int) $user->ID, $selected, true)); ?>> <?php echo esc_html($user->display_name); ?></label></p>
    <?php endforeach;
}

function linktema_save_plan_guides($post_id) {
    if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return;
    if (!isset($_POST['linktema_plan_guides_nonce']) || !wp_verify_nonce($_POST['linktema_plan_guides_nonce'], 'linktema_save_plan_guides')) return;
    if (!current_user_can('edit_post', $post_id)) return;

    $guide_ids = isset($_POST['linktema_plan_guide_ids']) && is_array($_POST['linktema_plan_guide_ids']) ? array_map('absint', $_POST['linktema_plan_guide_ids']) : [];
    $guide_ids = array_values(array_unique(array_filter($guide_ids, static function ($user_id) {
        return $user_id > 0 && get_userdata($user_id) instanceof WP_User;
    })));

    $author_id = (int) get_post_field('post_author', $post_id);
    if ($author_id > 0 && get_userdata($author_id) instanceof WP_User) {
        $guide_ids = array_values(array_diff($guide_ids, [$author_id]));
        array_unshift($guide_ids, $author_id);
    }

    update_post_meta($post_id, '_linktema_plan_guide_ids', $guide_ids);
}
add_action('save_post_post', 'linktema_save_plan_guides', 20);

/**
 * Prikaži caption featured slike ispod same slike na single stranici.
 */
function linktema_append_featured_caption($html, $post_id, $post_thumbnail_id) {
    if (!is_singular('post') || empty($post_thumbnail_id)) {
        return $html;
    }

    $caption = trim((string) get_post_field('post_excerpt', $post_thumbnail_id));
    if ($caption === '') {
        return $html;
    }

    $html .= '<p class="tw-photo-credit">Foto: ' . esc_html($caption) . '</p>';
    return $html;
}
add_filter('post_thumbnail_html', 'linktema_append_featured_caption', 10, 3);

/**
 * Admin post editor: sve kartice zatvorene, osim glavne.
 * Po defaultu ostavljamo otvoren Publish box (submitdiv).
 */
function linktema_collapse_post_cards_default() {
    $screen = get_current_screen();
    if (!$screen || $screen->base !== 'post') {
        return;
    }
    ?>
    <script>
      jQuery(function($) {
        const keepOpen = ['submitdiv']; // "glavna" kartica

        $('#poststuff .postbox').each(function() {
          const id = this.id || '';
          if (keepOpen.includes(id)) return;
          $(this).addClass('closed');
        });
      });
    </script>
    <?php
}
add_action('admin_footer-post.php', 'linktema_collapse_post_cards_default');
add_action('admin_footer-post-new.php', 'linktema_collapse_post_cards_default');

/**
 * Sakrij strelice za pomeranje kartica gore/dole u post editoru.
 * Toggle (otvori/zatvori) i drag&drop ostaju dostupni.
 */
function linktema_hide_postbox_order_arrows_css() {
    $screen = get_current_screen();
    if (!$screen || $screen->base !== 'post') {
        return;
    }
    ?>
    <style>
      #poststuff .postbox .handle-order-higher,
      #poststuff .postbox .handle-order-lower {
        display: none !important;
      }
    </style>
    <?php
}
add_action('admin_head-post.php', 'linktema_hide_postbox_order_arrows_css');
add_action('admin_head-post-new.php', 'linktema_hide_postbox_order_arrows_css');

/**
 * Sakrij "Add Media" samo za glavni post editor (content),
 * a ostavi dugmad u ACF WYSIWYG poljima.
 */
function linktema_hide_main_editor_add_media_css() {
    $screen = get_current_screen();
    if (!$screen || $screen->base !== 'post') {
        return;
    }
    ?>
    <style>
      #wp-content-media-buttons {
        display: none !important;
      }
    </style>
    <?php
}
add_action('admin_head-post.php', 'linktema_hide_main_editor_add_media_css');
add_action('admin_head-post-new.php', 'linktema_hide_main_editor_add_media_css');

/**
 * Registruj poseban status za arhivirane planove.
 */
function linktema_register_archived_post_status() {
    register_post_status('archived', [
        'label'                     => _x('Arhivirano', 'post status', 'linktema'),
        'public'                    => false,
        'internal'                  => false,
        'exclude_from_search'       => true,
        'show_in_admin_all_list'    => true,
        'show_in_admin_status_list' => true,
        'label_count'               => _n_noop(
            'Arhivirano <span class="count">(%s)</span>',
            'Arhivirano <span class="count">(%s)</span>',
            'linktema'
        ),
    ]);
}
add_action('init', 'linktema_register_archived_post_status');

/**
 * Pomoćna funkcija: prebaci post u archived status.
 */
function linktema_archive_post($post_id) {
    wp_update_post([
        'ID'          => (int) $post_id,
        'post_status' => 'archived',
    ]);
}

/**
 * Pri ponovnom korišćenju plana osveži Napomenu iz aktuelne ACF podrazumevane vrednosti.
 * ACF inače čuva staru vrednost u post meta podacima, pa promena Default Value ne bi
 * važila za post koji se vraća iz arhive.
 */
function linktema_refresh_default_note_on_unarchive($post_id) {
    if (!function_exists('get_field_object') || !function_exists('update_field')) {
        return;
    }

    $field = get_field_object('disclamer', $post_id, false, false);
    if (!is_array($field) || empty($field['key']) || !array_key_exists('default_value', $field)) {
        return;
    }

    $default_note = $field['default_value'];
    if (is_array($default_note) || is_object($default_note)) {
        return;
    }

    update_field($field['key'], (string) $default_note, $post_id);
}

/**
 * Vrati arhiviran post u publish status.
 */
function linktema_unarchive_post($post_id) {
    $post_id = (int) $post_id;
    $expire_date = get_post_meta($post_id, 'expire_date', true);

    /*
     * Ručno vraćanje ima prednost nad automatskim arhiviranjem za trenutni
     * datum isteka. Ako se expire_date kasnije promeni, automatska provera
     * ponovo normalno važi.
     */
    if ($expire_date !== '') {
        update_post_meta($post_id, '_linktema_manual_unarchive_expire_date', $expire_date);
    } else {
        delete_post_meta($post_id, '_linktema_manual_unarchive_expire_date');
    }

    /*
     * Zaštita u linktema_preserve_archived_status_on_save() sprečava da
     * obično snimanje forme slučajno vrati plan u publish. Obeležavamo ovu
     * internu, namernu akciju kako ta zaštita ne bi blokirala i dugme
     * „Vrati iz arhive” / bulk akciju.
     */
    $GLOBALS['linktema_unarchiving_post_ids'][$post_id] = true;

    $result = wp_update_post([
        'ID'          => (int) $post_id,
        'post_status' => 'publish',
    ], true);

    unset($GLOBALS['linktema_unarchiving_post_ids'][$post_id]);

    if (!is_wp_error($result)) {
        linktema_refresh_default_note_on_unarchive($post_id);
    }

    return $result;
}

/**
 * Pretvori expire_date vrednost u Ymd int format.
 * Ocekivani ACF return format: Ymd.
 */
function linktema_expire_to_ymd($raw) {
    if (is_numeric($raw) && strlen((string) $raw) === 8) {
        return (int) $raw;
    }

    if (is_string($raw) && trim($raw) !== '') {
        $raw = trim($raw);

        $dt = DateTime::createFromFormat('d/m/Y', $raw);
        if ($dt instanceof DateTime) {
            return (int) $dt->format('Ymd');
        }

        $ts = strtotime($raw);
        if ($ts !== false) {
            return (int) date('Ymd', $ts);
        }
    }

    return 0;
}

/**
 * Da li je post istekao prema expire_date polju.
 */
function linktema_is_post_expired($post_id) {
    $expire_date = get_post_meta($post_id, 'expire_date', true);

    if ($expire_date !== '' && $expire_date === get_post_meta($post_id, '_linktema_manual_unarchive_expire_date', true)) {
        return false;
    }

    $expire_ymd = linktema_expire_to_ymd($expire_date);
    if ($expire_ymd <= 0) {
        return false;
    }

    return $expire_ymd <= (int) wp_date('Ymd');
}

/**
 * Periodicno arhiviraj istekle planove da ne ostanu na frontend-u.
 */
function linktema_archive_expired_posts() {
    $q = new WP_Query([
        'post_type'      => 'post',
        'post_status'    => ['publish', 'draft'],
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => [
            [
                'key'     => 'expire_date',
                'compare' => 'EXISTS',
            ],
        ],
    ]);

    if (empty($q->posts)) {
        return;
    }

    foreach ($q->posts as $post_id) {
        if (linktema_is_post_expired($post_id)) {
            linktema_archive_post($post_id);
        }
    }
}
add_action('linktema_archive_expired_posts', 'linktema_archive_expired_posts');

/**
 * Ako je na snimanju datum vec prosao, odmah arhiviraj post.
 */
function linktema_maybe_archive_expired_post_on_save($post_id) {
    static $running = false;

    if ($running || wp_is_post_revision($post_id)) {
        return;
    }

    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'post') {
        return;
    }

    if (!in_array($post->post_status, ['publish', 'draft'], true)) {
        return;
    }

    if (!linktema_is_post_expired($post_id)) {
        return;
    }

    $running = true;
    linktema_archive_post($post_id);
    $running = false;
}
add_action('save_post_post', 'linktema_maybe_archive_expired_post_on_save', 20, 1);
add_action('acf/save_post', 'linktema_maybe_archive_expired_post_on_save', 20);

/**
 * Registruj hourly cron za proveru isteklih planova.
 */
function linktema_schedule_archive_expired_posts() {
    if (!wp_next_scheduled('linktema_archive_expired_posts')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'linktema_archive_expired_posts');
    }
}
add_action('init', 'linktema_schedule_archive_expired_posts');

/**
 * Cleanup cron event kada se tema promeni.
 */
function linktema_unschedule_archive_expired_posts() {
    $timestamp = wp_next_scheduled('linktema_archive_expired_posts');
    if ($timestamp) {
        wp_unschedule_event($timestamp, 'linktema_archive_expired_posts');
    }
}
add_action('switch_theme', 'linktema_unschedule_archive_expired_posts');

/**
 * Dodaj archived u admin status dropdown, da plan može lako da se vrati u publish.
 */
function linktema_add_archived_status_to_post_editor() {
    global $post;

    if (!$post || $post->post_type !== 'post') {
        return;
    }
    ?>
    <script>
      jQuery(function($) {
        const archivedLabel = 'Arhivirano';
        const archivedOption = '<option value="archived">' + archivedLabel + '</option>';

        if ($('#post_status option[value="archived"]').length === 0) {
          $('#post_status').append(archivedOption);
        }

        if ($('#hidden_post_status').val() === 'archived') {
          $('#post_status').val('archived');
          $('#post-status-display').text(archivedLabel);
          $('#publish').val('Save').text('Save');
          $('#save-post').val('Save').text('Save');
        }
      });
    </script>
    <?php
}
add_action('admin_footer-post.php', 'linktema_add_archived_status_to_post_editor');
add_action('admin_footer-post-new.php', 'linktema_add_archived_status_to_post_editor');

/**
 * Ako je post vec arhiviran, obicno snimanje iz edit forme ne sme da ga vrati u publish.
 * Vracanje u publish ide samo preko posebnog "Vrati iz arhive" dugmeta ili bulk akcije.
 */
function linktema_preserve_archived_status_on_save($data, $postarr) {
    if (empty($postarr['ID']) || $data['post_type'] !== 'post') {
        return $data;
    }

    $current_post = get_post((int) $postarr['ID']);
    if (!$current_post || $current_post->post_status !== 'archived') {
        return $data;
    }

    $post_id = (int) $postarr['ID'];
    if (!empty($GLOBALS['linktema_unarchiving_post_ids'][$post_id])) {
        return $data;
    }

    if ($data['post_status'] === 'publish') {
        $data['post_status'] = 'archived';
    }

    return $data;
}
add_filter('wp_insert_post_data', 'linktema_preserve_archived_status_on_save', 10, 2);

/**
 * Dodaj "Arhiviraj" dugme u publish box.
 */
function linktema_add_archive_button_to_submitbox() {
    global $post;

    if (!$post || $post->post_type !== 'post' || $post->post_status === 'archived') {
        return;
    }

    $archive_url = wp_nonce_url(
        admin_url('admin-post.php?action=linktema_archive_post&post_id=' . (int) $post->ID),
        'linktema_archive_post_' . (int) $post->ID
    );
    ?>
    <div class="misc-pub-section">
      <a class="button" href="<?php echo esc_url($archive_url); ?>">Arhiviraj</a>
      <p style="margin:8px 0 0;color:#646970;font-size:12px;">
        Arhiviran plan vise nije vidljiv na sajtu i ostaje dostupan samo u admin delu.
      </p>
    </div>
    <?php
}
add_action('post_submitbox_misc_actions', 'linktema_add_archive_button_to_submitbox');

/**
 * Dugme za otvaranje plana u prikazu spremnom za cuvanje kao PDF.
 */
function linktema_add_pdf_button_to_submitbox() {
    global $post;

    if (!$post || $post->post_type !== 'post' || !current_user_can('edit_post', $post->ID)) {
        return;
    }

    $pdf_url = add_query_arg('linktema_pdf', '1', get_permalink($post->ID));
    ?>
    <div class="misc-pub-section">
      <a class="button button-primary" href="<?php echo esc_url($pdf_url); ?>" target="_blank" rel="noopener">Sačuvaj kao PDF</a>
      <p style="margin:8px 0 0;color:#646970;font-size:12px;">Otvara plan u formatu spremnom za štampu i čuvanje kao PDF.</p>
    </div>
    <?php
}
add_action('post_submitbox_misc_actions', 'linktema_add_pdf_button_to_submitbox');

/**
 * Prikazi archived status u admin tabeli postova.
 */
function linktema_display_archived_post_state($states, $post) {
    if ($post->post_status === 'archived') {
        $states['archived'] = __('Arhivirano', 'linktema');
    }

    return $states;
}
add_filter('display_post_states', 'linktema_display_archived_post_state', 10, 2);

/**
 * Dodaj bulk akcije za arhiviranje i vracanje iz arhive.
 */
function linktema_register_archive_bulk_actions($bulk_actions) {
    $bulk_actions['linktema_archive_posts'] = 'Arhiviraj';
    $bulk_actions['linktema_unarchive_posts'] = 'Vrati iz arhive';

    return $bulk_actions;
}
add_filter('bulk_actions-edit-post', 'linktema_register_archive_bulk_actions');

/**
 * Obradi bulk akcije za arhiviranje i vracanje iz arhive.
 */
function linktema_handle_archive_bulk_actions($redirect_to, $doaction, $post_ids) {
    if ($doaction === 'linktema_archive_posts') {
        foreach ($post_ids as $post_id) {
            linktema_archive_post($post_id);
        }

        $redirect_to = add_query_arg('linktema_archived_count', count($post_ids), $redirect_to);
    }

    if ($doaction === 'linktema_unarchive_posts') {
        foreach ($post_ids as $post_id) {
            linktema_unarchive_post($post_id);
        }

        $redirect_to = add_query_arg('linktema_unarchived_count', count($post_ids), $redirect_to);
    }

    return $redirect_to;
}
add_filter('handle_bulk_actions-edit-post', 'linktema_handle_archive_bulk_actions', 10, 3);

/**
 * Admin notice nakon bulk arhiviranja / vracanja iz arhive.
 */
function linktema_archive_bulk_admin_notice() {
    if (!empty($_GET['linktema_archived_count'])) {
        $count = (int) $_GET['linktema_archived_count'];
        echo '<div class="notice notice-success is-dismissible"><p>' .
            esc_html(sprintf(_n('%d plan je arhiviran.', '%d planova je arhivirano.', $count, 'linktema'), $count)) .
            '</p></div>';
    }

    if (!empty($_GET['linktema_unarchived_count'])) {
        $count = (int) $_GET['linktema_unarchived_count'];
        echo '<div class="notice notice-success is-dismissible"><p>' .
            esc_html(sprintf(_n('%d plan je vracen iz arhive.', '%d planova je vraceno iz arhive.', $count, 'linktema'), $count)) .
            '</p></div>';
    }
}
add_action('admin_notices', 'linktema_archive_bulk_admin_notice');

/**
 * Obradi klik na "Arhiviraj" dugme sa edit strane.
 */
function linktema_handle_archive_post_action() {
    $post_id = isset($_GET['post_id']) ? (int) $_GET['post_id'] : 0;

    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_die('Nemate dozvolu za ovu akciju.');
    }

    check_admin_referer('linktema_archive_post_' . $post_id);
    linktema_archive_post($post_id);

    wp_safe_redirect(admin_url('post.php?post=' . $post_id . '&action=edit'));
    exit;
}
add_action('admin_post_linktema_archive_post', 'linktema_handle_archive_post_action');

/**
 * Obradi klik na "Vrati iz arhive" dugme sa edit strane.
 */
function linktema_handle_unarchive_post_action() {
    $post_id = isset($_GET['post_id']) ? (int) $_GET['post_id'] : 0;

    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_die('Nemate dozvolu za ovu akciju.');
    }

    check_admin_referer('linktema_unarchive_post_' . $post_id);
    linktema_unarchive_post($post_id);

    wp_safe_redirect(admin_url('post.php?post=' . $post_id . '&action=edit'));
    exit;
}
add_action('admin_post_linktema_unarchive_post', 'linktema_handle_unarchive_post_action');

/**
 * Dodaj "Vrati iz arhive" dugme kada je post vec arhiviran.
 */
function linktema_add_unarchive_button_to_submitbox() {
    global $post;

    if (!$post || $post->post_type !== 'post' || $post->post_status !== 'archived') {
        return;
    }

    $unarchive_url = wp_nonce_url(
        admin_url('admin-post.php?action=linktema_unarchive_post&post_id=' . (int) $post->ID),
        'linktema_unarchive_post_' . (int) $post->ID
    );
    ?>
    <div class="misc-pub-section">
      <a class="button" href="<?php echo esc_url($unarchive_url); ?>">Vrati iz arhive</a>
    </div>
    <?php
}
add_action('post_submitbox_misc_actions', 'linktema_add_unarchive_button_to_submitbox');
