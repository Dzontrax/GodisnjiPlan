<?php
/**
 * single.php
 *
 * Napomena:
 * - tw_meta() je sada u functions.php (kao što si sredio).
 * - Ovaj single.php ostaje “samostalan” (ne koristi get_header/get_footer).
 */
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php bloginfo('name'); ?></title>

  <!-- Bootstrap -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

  <!-- Raleway font -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Raleway:wght@300;400;500;600;700&display=swap" rel="stylesheet">


  <?php wp_head(); ?>
</head>

<body <?php body_class('bg-light'); ?>>
<?php wp_body_open(); ?>

<div class="container my-5">
  <div class="row justify-content-center">
    <div class="col-12 col-lg-8">

      <!-- PAPER -->
      <div class="bg-white border shadow-sm tw-doc">

        <!-- HEADER (od ivice do ivice PAPIRA) -->
        <div class="tw-doc-header d-flex align-items-start justify-content-between">
        <div class="tw-doc-badge">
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
              <?php
                $header_year = wp_date('Y');
                foreach (['action_date', 'action_end_date'] as $date_field) {
                  $date_value = function_exists('get_field') ? get_field($date_field, get_the_ID(), false) : get_post_meta(get_the_ID(), $date_field, true);
                  if (is_scalar($date_value) && preg_match('/^(\d{4})/', trim((string) $date_value), $matches)) {
                    $header_year = $matches[1];
                    break;
                  }
                }
                echo esc_html($header_year);
              ?>
            </text>
          </svg>
		</div>
        <div class="tw-doc-logo">
    		<img src="<?php echo get_template_directory_uri(); ?>/assets/logo.png" alt="Logo">
  		</div>
		</div>

         
       

        <!-- CONTENT with padding -->
        <div class="p-4 p-md-5">

          <a href="<?php echo esc_url(home_url('/')); ?>" class="text-decoration-none text-muted mb-3 d-inline-block">
            ← Nazad
          </a>

          <?php if (have_posts()) : while (have_posts()) : the_post(); ?>

            <?php
              $post_id  = get_the_ID();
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

            <?php if (has_post_thumbnail()) : ?>
              <div class="tw-hero-image">
                <?php the_post_thumbnail('full', ['class' => 'tw-hero-img']); ?>
              </div>
            <?php endif; ?>

            <div style="text-align: justify; font-size: 1.05rem; line-height: 1.7;">
              <?php the_content(); ?>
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
              $author_id = (int) get_post_field('post_author', $post_id);
              $guides = [];

              // Vodiče biraš čekboksom na samoj akciji.
              $has_saved_selection = metadata_exists('post', $post_id, '_linktema_plan_guide_ids');
              $selected_guide_ids = get_post_meta($post_id, '_linktema_plan_guide_ids', true);
              $selected_guide_ids = is_array($selected_guide_ids) ? array_map('absint', $selected_guide_ids) : [];
              if (!$has_saved_selection) {
                $selected_guide_ids = $author_id > 0 ? [$author_id] : [];
              }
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
                  style="width:150px;height:150px;object-fit:cover;border-radius:50%;"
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

            <!-- KONDICIONI I TEHNIČKI NIVO -->
            <?php $technical_level = get_field('technical_level', $post_id); ?>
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
            <?php $equipement = get_field('equipement', $post_id); ?>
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
            <?php $disclamer = get_field('disclamer', $post_id); ?>
            <?php if (!empty($disclamer)) : ?>
              <div class="mt-5">
                <h3 class="mb-3">NAPOMENA</h3>
                <hr class="tw-hr">
                <div class="mt-3">
                  <?php echo apply_filters('the_content', $disclamer); ?>
                </div>
              </div>
            <?php endif; ?>

          <?php endwhile; endif; ?>

        </div><!-- /p-4 p-md-5 -->
          <!-- PLAVI FOOTER -->
            <?php
              $footer_post_id = isset($post_id) ? (int) $post_id : (int) get_queried_object_id();
              $contact_data = $footer_post_id ? get_field('contact_data', $footer_post_id) : '';
            ?>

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
      </div><!-- /paper -->

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<?php wp_footer(); ?>
</body>
</html>
