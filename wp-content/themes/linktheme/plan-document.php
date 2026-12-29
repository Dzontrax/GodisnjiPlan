<?php
defined('ABSPATH') || exit;
// The web page and the email attachment render the same saved plan.
$post_id = (int) $args['post_id'];
$plan_pdf = !empty($args['pdf']);
$header_year = wp_date('Y');
foreach (['action_date', 'action_end_date'] as $date_field) {
    $date = linktema_action_date_object($post_id, $date_field);
    if ($date) {
        $header_year = $date->format('Y');
        break;
    }
}
?>
<!-- HEADER -->
<div class="tw-doc-header d-flex align-items-start justify-content-between">
<div class="tw-doc-badge">
  <?php if ($plan_pdf) : ?>
    <span class="tw-year"><?php echo esc_html($header_year); ?></span>
  <?php else : ?>
  <svg viewBox="0 0 200 260" xmlns="http://www.w3.org/2000/svg">
    <!-- telo -->
    <path d="
      M30 0
      H170
      V260
      L100 190
      L30 260
      Z
    " fill="#4A8FC2"/>

    <!-- godina -->
    <text x="100"
          y="120"
          text-anchor="middle"
          font-size="54"
          font-weight="800"
          fill="#FFFFFF"
          font-family="Raleway, Arial, sans-serif">
      <?php echo esc_html($header_year); ?>
    </text>
  </svg>
  <?php endif; ?>
</div>
<div class="tw-doc-logo">
  <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/logo.png'); ?>" alt="Logo">
</div>
</div>

<!-- CONTENT with padding -->
<div class="p-4 p-md-5">

  <?php if (!$plan_pdf) : ?>
  <a href="<?php echo esc_url(home_url('/')); ?>" class="text-decoration-none text-muted mb-3 d-inline-block">
    ← Nazad
  </a>
  <?php endif; ?>

    <?php
      $dates    = linktema_action_dates_label($post_id);
      $subtitle = tw_meta($post_id, 'hero_subtitle');
      $category_names = wp_get_post_terms($post_id, 'category', [
        'fields'  => 'names',
        'orderby' => 'term_order',
        'order'   => 'ASC',
      ]);
      $category_names = is_wp_error($category_names) ? [] : $category_names;
    ?>

    <div class="tw-single-title-wrap">
      <?php if (!empty($category_names)) : ?>
        <div class="tw-single-category" style="display:block; width:100%; color:#6c757d; font-size:10px; line-height:1.2; margin:0 0 6px; text-align:center !important; text-transform:uppercase !important;">
          <?php echo esc_html(implode(' / ', $category_names)); ?>
        </div>
      <?php endif; ?>
      <h1 style="font-size: 2em" class="text-center mb-2"><?php the_title(); ?></h1>
      <hr style="margin: 20px 0;" class="tw-hr mx-auto">
      <?php if ($subtitle !== '') : ?>
        <h2 style="font-size: 1.5em;" class="text-center fw-semibold mb-2">
          <?php echo esc_html($subtitle); ?>
        </h2>
      <?php endif; ?>

      <?php if ($dates !== '') : ?>
        <p style="font-size:1.5em;" class="text-center text-muted mb-4">
          <?php echo esc_html($dates); ?>
        </p>
      <?php endif; ?>
    </div>

    <?php if (has_post_thumbnail($post_id)) : ?>
      <div class="tw-hero-image">
        <?php echo get_the_post_thumbnail($post_id, $plan_pdf ? 'large' : 'full', ['class' => 'tw-hero-img']); ?>
        <?php if ($plan_pdf && !is_singular('post') && ($credit = wp_get_attachment_caption(get_post_thumbnail_id($post_id)))) : ?>
          <p class="tw-photo-credit">Foto: <?php echo esc_html($credit); ?></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div style="text-align: justify; font-size: 1.05rem; line-height: 1.7;">
      <?php
        if ($plan_pdf) {
          echo apply_filters('the_content', get_post_field('post_content', $post_id, 'raw'));
        } else {
          the_content();
        }
      ?>
    </div>

    <!-- PLAN AKCIJE -->
    <h3 style="margin-top: 45px !important;">PLAN AKCIJE</h3>
      <hr class="tw-hr">

        <?php
        for ($i = 1; $i <= 5; $i++) {
          $day_title = tw_meta($post_id, "day_{$i}_title");
          $day_text  = function_exists('get_field') ? get_field("day_{$i}_text", $post_id) : tw_meta($post_id, "day_{$i}_text");

          if ($day_title === '' && empty($day_text)) continue;
        ?>
          <div class="mb-4">

            <?php if ($day_title !== '') : ?>
              <h4 class="fw-bold"><?php echo esc_html($day_title); ?></h4>
            <?php endif; ?>

            <?php if (!empty($day_text)) : ?>
              <div class="tw-day-content" style="text-align: justify;">
                <?php
                  $day_text_safe = is_string($day_text) ? $day_text : '';
                  echo apply_filters('the_content', $day_text_safe);
                ?>
              </div>
            <?php endif; ?>

          </div>
        <?php } ?>

    <!-- TROŠKOVI + OBUHVAĆENO / NIJE OBUHVAĆENO (ACF) -->
    <?php
      $total_cost   = get_field('total_cost', $post_id);
      $included     = get_field('included', $post_id, false);      // raw
      $not_included = get_field('not_included', $post_id, false);  // raw

      if (is_array($included) || is_object($included)) $included = '';
      if (is_array($not_included) || is_object($not_included)) $not_included = '';
    ?>

    <?php if (!empty($total_cost) || !empty($included) || !empty($not_included)) : ?>

      <?php if (!empty($total_cost)) : ?>
        <h4 class="fw-bold mb-2">KOTIZACIJA: <?php echo esc_html($total_cost); ?></h4>
        <hr class="tw-hr">
        <div class="mb-4"></div>
      <?php endif; ?>

      <?php if (!empty($included)) : ?>
        <h4 class="fw-bold mb-2">Organizacijom obuhvaćeno</h4>
        <div class="mb-4">
          <?php echo apply_filters('the_content', $included); ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($not_included)) : ?>
        <h4 class="fw-bold mb-2">Organizacijom NIJE obuhvaćeno</h4>
        <div>
          <?php echo apply_filters('the_content', $not_included); ?>
        </div>
      <?php endif; ?>

    <?php endif; ?>

    <!-- VODIČI (USER META, BEZ ACF) -->
    <h3 style="margin-top:45px !important;">VODIČI</h3>
    <hr class="tw-hr">

    <?php
      $guides = [];

      // Čekboksom biraš koliko vodiča prikazuješ; autor je uvek prvi.
      $selected_guide_ids = function_exists('linktema_plan_guide_ids') ? linktema_plan_guide_ids($post_id) : [];
      foreach ($selected_guide_ids as $guide_id) {
        $guide = get_userdata($guide_id);
        if ($guide instanceof WP_User) {
          $guides[] = $guide;
        }
      }

      foreach ($guides as $u) :
        $name  = $u->display_name;
        $email = get_user_meta($u->ID, 'guide_public_email', true);
        if (empty($email)) {
          $email = $u->user_email;
        }

        $title = get_user_meta($u->ID, 'guide_title', true);
        $phone = get_user_meta($u->ID, 'guide_phone', true);
        $photo = get_user_meta($u->ID, 'guide_photo', true);
        $photo_url = !empty($photo) ? $photo : get_avatar_url($u->ID, ['size' => 400]);

        if (empty($title)) {
          $title = 'Vodič IB kategorije po UIAA';
        }
    ?>
    <div class="row align-items-center mb-5">
      <div class="col-md-8 text-md-start text-center">
        <h4 class="fw-bold mb-2"><?php echo esc_html($name); ?></h4>

        <?php if (!empty($title)) : ?>
          <div class="text-muted mb-3"><?php echo esc_html($title); ?></div>
        <?php endif; ?>

        <?php if (!empty($email)) : ?>
          <div>
            <a href="mailto:<?php echo esc_attr($email); ?>" class="text-decoration-none">
              <?php echo esc_html($email); ?>
            </a>
          </div>
        <?php endif; ?>

        <?php if (!empty($phone)) : ?>
          <div class="mt-1"><?php echo esc_html($phone); ?></div>
        <?php endif; ?>
      </div>

      <div class="col-md-4 text-center text-md-end mt-4 mt-md-0">
        <img
          src="<?php echo esc_url($photo_url); ?>"
          alt="<?php echo esc_attr($name); ?>"
          <?php if (!$plan_pdf) : ?>style="width:150px;height:150px;object-fit:cover;border-radius:50%;"<?php endif; ?>
        >
      </div>
    </div>
    <?php endforeach; ?>

    <!-- OTKAZIVANJE -->
    <?php $cancelation = get_field('cancelation', $post_id); ?>
    <?php if (!empty($cancelation)) : ?>
      <div class="mb-4">
        <h4 class="fw-bold mb-3">Prijave</h4>
        <hr class="tw-hr">
        <div>
          <?php echo apply_filters('the_content', $cancelation); ?>
        </div>
      </div>
    <?php endif; ?>

    <?php
      $technical_level = get_field('technical_level', $post_id);
      $equipement = get_field('equipement', $post_id);
      $disclamer = get_field('disclamer', $post_id);
      $contact_data = linktema_plan_contact_data($post_id);
      // Let every note item use the space left on the page, independently of the footer.
      $group_footer = $plan_pdf && !empty($contact_data) && empty($disclamer);
    ?>
    <?php if ($group_footer && empty($equipement)) : ?>
      <div class="tw-plan-ending">
    <?php endif; ?>
    <!-- KONDICIONI I TEHNIČKI NIVO -->
    <?php if (!empty($technical_level)) : ?>
      <div class="mt-5">
        <h3 class="mb-3">KONDICIONI I TEHNIČKI NIVO TURE</h3>
        <hr class="tw-hr">
        <div class="mt-3">
          <?php echo apply_filters('the_content', $technical_level); ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- OPREMA -->
    <?php if ($group_footer && !empty($equipement)) : ?>
      <div class="tw-plan-ending">
    <?php endif; ?>
    <?php if (!empty($equipement)) : ?>
      <div class="mt-5">
        <h3 class="mb-3">OPREMA</h3>
        <hr class="tw-hr">
        <div class="mt-3">
          <?php echo apply_filters('the_content', $equipement); ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- NAPOMENA -->
    <?php if (!empty($disclamer)) : ?>
      <div class="mt-5">
        <h3 class="mb-3">NAPOMENA</h3>
        <hr class="tw-hr">
        <div class="mt-3 tw-plan-note">
          <?php
            $note_html = apply_filters('the_content', $disclamer);
            if ($plan_pdf) {
              // Older plans store a whole bulleted list as one manually wrapped paragraph.
              $note_html = preg_replace_callback('~<p>\s*([●•](?:[^<]|<br\s*/?>)*)</p>~iu', static function ($match) {
                $items = preg_split('~<br\s*/?>\s*(?=[●•])~iu', $match[1]);
                $items = preg_replace('~\s*<br\s*/?>\s*~iu', ' ', $items);
                return '<p class="tw-note-item">' . implode('</p><p class="tw-note-item">', $items) . '</p>';
              }, $note_html);
            }
            echo $note_html;
          ?>
        </div>
      </div>
    <?php endif; ?>

<?php if (!$group_footer) : ?>
</div><!-- /p-4 p-md-5 -->
<?php endif; ?>

<!-- PLAVI FOOTER -->
<div class="tw-doc-footer">
  <div class="container-fluid">
    <div class="row h-100">

      <!-- LEVA KOLONA -->
      <div class="col-12 col-md-6 text-start">
        <?php if (!empty($contact_data)) : ?>
          <?php echo apply_filters('the_content', $contact_data); ?>
        <?php endif; ?>
      </div>

      <!-- DESNA KOLONA -->
      <div class="col-12 col-md-6 text-md-end mt-3 mt-md-0">

      </div>

    </div>
  </div>
</div>
<?php if ($group_footer) : ?>
  </div><!-- /tw-plan-ending -->
</div><!-- /p-4 p-md-5 -->
<?php endif; ?>
