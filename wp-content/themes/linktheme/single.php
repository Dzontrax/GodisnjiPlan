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

        <?php while (have_posts()) : the_post(); ?>
          <?php get_template_part('plan-document', null, ['post_id' => get_the_ID()]); ?>
        <?php endwhile; ?>
      </div><!-- /paper -->

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<?php wp_footer(); ?>
</body>
</html>
