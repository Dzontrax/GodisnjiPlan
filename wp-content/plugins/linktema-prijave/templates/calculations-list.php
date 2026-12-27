<?php defined('ABSPATH') || exit; ?>
<div class="wrap linktema-calculations-page">
    <h1>Kalkulacije</h1>
    <p>Svaka akcija automatski dobija jednu kalkulaciju. Za ponovljenu akciju kloniraj post — klon dobija novu kalkulaciju.</p>

    <h2>Akcije</h2>
    <form method="get" class="linktema-search-form">
        <input type="hidden" name="page" value="linktema-calculations">
        <input type="hidden" name="linktema_tab" value="<?php echo esc_attr($active_tab); ?>">
        <input class="regular-text" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Pretraži akcije">
        <select name="linktema_year" aria-label="Filtriraj po godini">
            <option value="">Sve godine</option>
            <?php foreach ($years as $year) : ?><option value="<?php echo esc_attr($year); ?>" <?php selected($selected_year, $year); ?>><?php echo esc_html($year); ?></option><?php endforeach; ?>
        </select>
        <button class="button">Pretraži</button>
        <?php if ($search !== '' || $selected_year) : ?>
            <a class="button" href="<?php echo esc_url(add_query_arg(['page' => 'linktema-calculations', 'linktema_tab' => $active_tab], admin_url('admin.php'))); ?>">Poništi</a>
        <?php endif; ?>
    </form>
    <p><strong>Statistika<?php echo $selected_year ? ' za ' . esc_html($selected_year) . '.' : ''; ?>:</strong> Ukupno prijava: <?php echo esc_html($year_stats['registrations']); ?> &nbsp;|&nbsp; Jedinstveni učesnici: <?php echo esc_html($year_stats['unique_participants']); ?></p>
    <p><a class="button" href="<?php echo esc_url($all_emails_export_url); ?>">Export svih mejlova</a><?php if ($year_emails_export_url) : ?> <a class="button" href="<?php echo esc_url($year_emails_export_url); ?>">Export mejlova za <?php echo esc_html($selected_year); ?></a><?php endif; ?> <a class="button" href="<?php echo esc_url(admin_url('edit.php?post_status=trash')); ?>">Otpad objava</a></p>

    <?php if (($list_notice ?? '') === 'calculation-deleted') : ?><div class="notice notice-success is-dismissible"><p>Kalkulacija je obrisana.</p></div><?php endif; ?>
    <?php if (($list_notice ?? '') === 'calculations-deleted') : ?><div class="notice notice-success is-dismissible"><p>Odabrane akcije, njihove kalkulacije i učesnici su prebačeni u otpad.</p></div><?php endif; ?>
    <?php if (($list_notice ?? '') === 'no-calculations-selected') : ?><div class="notice notice-warning is-dismissible"><p>Prvo odaberi najmanje jednu akciju.</p></div><?php endif; ?>
    <?php if (($list_notice ?? '') === 'no-bulk-action') : ?><div class="notice notice-warning is-dismissible"><p>Prvo izaberi bulk akciju.</p></div><?php endif; ?>

    <?php $render_table = static function ($items, $empty_message, $is_past = false) use ($participant_counts, $guide_names) { ?>
        <table class="widefat striped">
            <thead><tr><?php if ($is_past) : ?><th class="check-column"><input type="checkbox" class="linktema-select-all" aria-label="Odaberi sve akcije"></th><?php endif; ?><th>Akcija</th><th>Termin</th><th>Vodič</th><th>Status</th><th>Učesnici</th><th></th></tr></thead>
            <tbody>
            <?php if (empty($items)) : ?>
                <tr><td colspan="<?php echo $is_past ? '7' : '6'; ?>"><?php echo esc_html($empty_message); ?></td></tr>
            <?php endif; ?>
            <?php foreach ($items as $calculation) : ?>
                <?php
                $term = function_exists('linktema_action_dates_label') ? linktema_action_dates_label($calculation->post_id) : '';
                if ($term === '' && function_exists('get_field')) {
                    $term = trim((string) get_field('hero_date', $calculation->post_id));
                }
                if ($term === '') {
                    $term = $calculation->action_date ?: '';
                    if ($calculation->end_date) $term .= ($term ? ' — ' : '') . $calculation->end_date;
                }
                $delete_url = wp_nonce_url(admin_url('admin-post.php?action=linktema_delete_calculation&calculation_id=' . (int) $calculation->id), 'linktema_delete_calculation_' . (int) $calculation->id);
                $is_cancelled = !empty($calculation->is_cancelled) || get_post_meta($calculation->post_id, '_linktema_is_cancelled', true) === '1';
                $cancellation_reason = !empty($calculation->cancellation_reason) ? $calculation->cancellation_reason : get_post_meta($calculation->post_id, '_linktema_cancellation_reason', true);
                ?>
                <tr>
                    <?php if ($is_past) : ?><th class="check-column"><input type="checkbox" name="calculation_ids[]" value="<?php echo esc_attr((int) $calculation->id); ?>" aria-label="Odaberi akciju <?php echo esc_attr(get_the_title($calculation->post_id)); ?>"></th><?php endif; ?>
                    <td><a href="<?php echo esc_url(add_query_arg(['page' => 'linktema-calculations', 'calculation_id' => (int) $calculation->id], admin_url('admin.php'))); ?>"><?php echo esc_html(get_the_title($calculation->post_id)); ?></a></td>
                    <td><?php echo esc_html($term ?: '—'); ?></td>
                    <td><?php echo esc_html($guide_names[(int) $calculation->id] ?? '—'); ?></td>
                    <td><?php if ($is_cancelled) : ?><span class="linktema-cancelled-status">Otkazano</span><br><span class="description"><?php echo esc_html($cancellation_reason); ?></span><?php else : ?>—<?php endif; ?></td>
                    <td><?php echo esc_html($participant_counts[(int) $calculation->id] ?? 0); ?></td>
                    <td><a class="linktema-delete-calculation" href="<?php echo esc_url($delete_url); ?>" title="Obriši kalkulaciju" aria-label="Obriši kalkulaciju" onclick="return confirm('Obrisati kalkulaciju i sve njene učesnike? Post akcije ostaje.');">×</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php }; ?>

    <?php $bulk_actions = static function ($position) { ?>
        <div class="tablenav <?php echo esc_attr($position); ?>">
            <div class="alignleft actions bulkactions">
                <label for="bulk-action-selector-<?php echo esc_attr($position); ?>" class="screen-reader-text">Izaberi bulk akciju</label>
                <select name="bulk_action_<?php echo esc_attr($position); ?>" id="bulk-action-selector-<?php echo esc_attr($position); ?>">
                    <option value="">Bulk actions</option>
                    <option value="trash">Premesti u otpad</option>
                </select>
                <input type="submit" class="button action" value="Primeni">
            </div>
            <br class="clear">
        </div>
    <?php }; ?>

    <div class="nav nav-tabs linktema-calculation-tabs" role="tablist" aria-label="Prikaz kalkulacija">
        <button type="button" class="nav-link linktema-calculation-tab <?php echo $active_tab === 'current' ? 'active' : ''; ?>" data-tab="current" data-target="linktema-current-calculations" role="tab" aria-selected="<?php echo $active_tab === 'current' ? 'true' : 'false'; ?>">Aktuelne akcije</button>
        <button type="button" class="nav-link linktema-calculation-tab <?php echo $active_tab === 'past' ? 'active' : ''; ?>" data-tab="past" data-target="linktema-past-calculations" role="tab" aria-selected="<?php echo $active_tab === 'past' ? 'true' : 'false'; ?>">Prošle akcije</button>
    </div>

    <div id="linktema-current-calculations" class="linktema-calculation-tab-panel" role="tabpanel"<?php echo $active_tab === 'past' ? ' hidden' : ''; ?>>
        <?php $render_table($calculations, 'Još nema aktuelnih akcija sa kalkulacijom.'); ?>
    </div>

    <div id="linktema-past-calculations" class="linktema-calculation-tab-panel" role="tabpanel"<?php echo $active_tab === 'past' ? '' : ' hidden'; ?>>
        <p class="description">Ovde su akcije čiji je post status postavljen na „Archived / Arhivirano”. Kalkulacija i učesnici ostaju sačuvani.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="linktema-bulk-delete-form" onsubmit="return !Array.from(this.querySelectorAll('select')).some(function (select) { return select.value === 'trash'; }) || confirm('Obrisati odabrane akcije, njihove kalkulacije i sve učesnike? Akcije će biti prebačene u WordPress otpad.');">
            <input type="hidden" name="action" value="linktema_bulk_delete_calculations">
            <?php wp_nonce_field('linktema_bulk_delete_calculations'); ?>
            <?php $bulk_actions('top'); ?>
            <?php $render_table($past_calculations, 'Još nema arhiviranih akcija.', true); ?>
        </form>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.linktema-calculation-tab').forEach(function (tab) {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.linktema-calculation-tab').forEach(function (item) {
                    item.classList.remove('active');
                    item.setAttribute('aria-selected', 'false');
                });
                document.querySelectorAll('.linktema-calculation-tab-panel').forEach(function (panel) { panel.hidden = true; });
                tab.classList.add('active');
                tab.setAttribute('aria-selected', 'true');
                document.getElementById(tab.dataset.target).hidden = false;
                var url = new URL(window.location.href);
                url.searchParams.set('linktema_tab', tab.dataset.tab);
                window.history.replaceState({}, '', url);
                var tabInput = document.querySelector('.linktema-search-form input[name="linktema_tab"]');
                if (tabInput) tabInput.value = tab.dataset.tab;
            });
        });
        document.querySelectorAll('.linktema-select-all').forEach(function (selectAll) {
            selectAll.addEventListener('change', function () {
                var table = selectAll.closest('table');
                table.querySelectorAll('tbody input[name="calculation_ids[]"]').forEach(function (checkbox) {
                    checkbox.checked = selectAll.checked;
                });
            });
        });
    });
    </script>
</div>
