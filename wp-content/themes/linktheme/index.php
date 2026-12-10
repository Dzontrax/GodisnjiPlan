<?php ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php bloginfo('name'); ?></title>

  <!-- Bootstrap -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

  <?php wp_head(); ?>
</head>

<body class="bg-light">
<?php wp_body_open(); ?>

<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-12 col-md-6 col-lg-5">

      <h1 class="text-center mb-4">GODIŠNJI PLAN <?php echo esc_html(wp_date('Y')); ?></h1>
      <?php
        $home_guides = get_users([
          'orderby' => 'display_name',
          'order'   => 'ASC',
          'number'  => 2,
          'meta_query' => [
            'relation' => 'OR',
            [
              'key'     => 'guide_show_on_frontend',
              'value'   => '1',
              'compare' => '=',
            ],
            [
              'key'     => 'guide_show_on_frontend',
              'compare' => 'NOT EXISTS',
            ],
          ],
        ]);
      ?>
      <?php if (!empty($home_guides)) : ?>
        <div class="index-guides-strip">
          <?php foreach ($home_guides as $u) :
            $guide_name = $u->display_name;
            $guide_photo = get_user_meta($u->ID, 'guide_photo', true);
            $guide_photo_url = !empty($guide_photo) ? $guide_photo : get_avatar_url($u->ID, ['size' => 100]);
            $guide_info = get_the_author_meta('description', $u->ID);
          ?>
            <div class="index-guide-item">
              <img class="index-guide-avatar" src="<?php echo esc_url($guide_photo_url); ?>" alt="<?php echo esc_attr($guide_name); ?>">
              <div class="index-guide-name"><?php echo esc_html($guide_name); ?></div>
              <?php if (!empty($guide_info)) : ?>
                <div class="index-guide-info"><?php echo esc_html($guide_info); ?></div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php
        // Stariji postovi gore, noviji dole
        $paged = max(1, get_query_var('paged'));

        $q = new WP_Query([
          'post_type'      => 'post',
          'posts_per_page' => 50,
          'orderby'        => 'date',
          'order'          => 'ASC',
          'paged'          => $paged,
        ]);

        if ($q->have_posts()) :
          while ($q->have_posts()) : $q->the_post();

            $post_id  = get_the_ID();
            $subtitle = function_exists('get_field') ? get_field('hero_subtitle', $post_id) : '';
            $date     = function_exists('get_field') ? get_field('hero_date', $post_id) : '';

      ?>

        <div class="index-post-card card mb-3 border rounded-3 shadow-sm text-dark">
          <div class="card-body p-0">
            <div class="index-post-layout">
              <div class="index-post-image-wrap">
                <?php if (has_post_thumbnail()) : ?>
                  <?php the_post_thumbnail('medium', ['class' => 'index-post-image']); ?>
                <?php endif; ?>
              </div>

              <div class="index-post-content text-center">
                <h5 class="index-post-title"><?php the_title(); ?></h5>

                <?php if (!empty($subtitle)) : ?>
                  <p class="index-post-subtitle"><?php echo esc_html($subtitle); ?></p>
                <?php endif; ?>

                <?php if (!empty($date)) : ?>
                  <p class="index-post-date"><?php echo esc_html($date); ?></p>
                <?php endif; ?>
              </div>
              <span class="index-card-dots" aria-hidden="true"><span></span><span></span><span></span></span>
            </div>
          </div>
        </div>

      <?php
          endwhile;
          wp_reset_postdata();
        endif;
      ?>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<?php wp_footer(); ?>
</body>
</html>
