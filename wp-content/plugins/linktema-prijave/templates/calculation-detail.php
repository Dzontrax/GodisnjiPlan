<?php defined('ABSPATH') || exit;

$report_guide_ids = function_exists('linktema_plan_guide_ids') ? linktema_plan_guide_ids((int) $calculation->post_id) : get_post_meta((int) $calculation->post_id, '_linktema_plan_guide_ids', true);
$report_guide_ids = is_array($report_guide_ids) ? array_values(array_filter(array_map('absint', $report_guide_ids))) : [];
if (!$report_guide_ids) {
    $report_guide_ids = [(int) get_post_field('post_author', (int) $calculation->post_id)];
}
$report_guide = !empty($report_guide_ids[0]) ? get_userdata($report_guide_ids[0]) : null;
$report_guide_name = '';
$report_guide_membership_number = '';
if ($report_guide instanceof WP_User) {
    $report_guide_name = trim($report_guide->first_name . ' ' . $report_guide->last_name);
    if ($report_guide_name === '') $report_guide_name = $report_guide->display_name;
    $report_guide_membership_number = (string) get_user_meta($report_guide->ID, 'guide_membership_number', true);
}
?>
<div class="wrap linktema-calculation-detail">
    <h1>Kalkulacija: <?php echo esc_html(get_the_title($calculation->post_id)); ?></h1>
    <p><a href="<?php echo esc_url(admin_url('admin.php?page=linktema-calculations')); ?>">← Sve kalkulacije</a> &nbsp;|&nbsp; Akcija: <strong><?php echo esc_html(get_the_title($calculation->post_id)); ?></strong></p>
    <p data-transport-types="van rental" <?php if ($transport['type'] === 'flight') echo 'hidden'; ?>><strong>Još slobodnih mesta u kombiju:</strong> <span id="linktema-free-seats" data-capacity="<?php echo esc_attr($van_passenger_seats); ?>"><?php echo esc_html(max(0, $van_passenger_seats - $passengers)); ?></span> <span class="description">(maksimalno <?php echo esc_html($van_passenger_seats); ?> učesnika + vodič)</span></p>
    <?php if ($deposit_notice === 'sent') : ?><div class="notice notice-success is-dismissible"><p>Akontacija je poslata mejlom.</p></div><?php endif; ?>
    <?php if ($deposit_notice === 'failed') : ?><div class="notice notice-error"><p>Mejl za akontaciju nije poslat.</p></div><?php endif; ?>
    <?php if ($deposit_notice === 'missing-email') : ?><div class="notice notice-error"><p>Ovaj učesnik nema unet mejl.</p></div><?php endif; ?>
    <?php if ($risk_statement_notice === 'sent') : ?><div class="notice notice-success is-dismissible"><p>Link za izjavu o rizicima je poslat učesniku.</p></div><?php endif; ?>
    <?php if ($risk_statement_notice === 'pdf-resent') : ?><div class="notice notice-success is-dismissible"><p>PDF potvrda je ponovo poslata učesniku.</p></div><?php endif; ?>
    <?php if ($risk_statement_notice === 'form-resent') : ?><div class="notice notice-success is-dismissible"><p>Nova forma za izjavu o rizicima je poslata učesniku. Prethodna potvrda je zamenjena novom formom.</p></div><?php endif; ?>
    <?php if ($risk_statement_notice === 'failed') : ?><div class="notice notice-error"><p>Mejl za izjavu o rizicima nije poslat.</p></div><?php endif; ?>
    <?php if ($risk_statement_notice === 'risk-missing-email') : ?><div class="notice notice-error"><p>Ovaj učesnik nema unet mejl.</p></div><?php endif; ?>
    <?php if ($deposit_notice === 'missing-payment-settings') : ?><div class="notice notice-error"><p>Unesi akontaciju, primaoca i broj računa pre slanja.</p></div><?php endif; ?>
    <?php if ($cancellation_notice === 'reason-required') : ?><div class="notice notice-error"><p>Za otkazanu akciju unesi razlog otkazivanja.</p></div><?php endif; ?>
    <?php if ($trip_info_notice === 'saved') : ?><div class="notice notice-success is-dismissible"><p>Trip information text has been saved.</p></div><?php endif; ?>
    <?php if ($trip_info_sent) : ?><div class="notice notice-success is-dismissible"><p>Info pred put je poslat na <?php echo esc_html($trip_info_sent); ?> <?php echo $trip_info_sent === 1 ? 'adresu' : 'adresa'; ?>.</p></div><?php endif; ?>
    <?php if ($trip_info_failed) : ?><div class="notice notice-error"><p>Slanje nije uspelo za <?php echo esc_html($trip_info_failed); ?> <?php echo $trip_info_failed === 1 ? 'adresu' : 'adresa'; ?>.</p></div><?php endif; ?>
    <?php if ($cancellation_email_notice === 'saved') : ?><div class="notice notice-success is-dismissible"><p>Cancellation email text has been saved.</p></div><?php endif; ?>
    <?php if ($cancellation_email_sent) : ?><div class="notice notice-success is-dismissible"><p>Mejl o otkazivanju je poslat na <?php echo esc_html($cancellation_email_sent); ?> <?php echo $cancellation_email_sent === 1 ? 'adresu' : 'adresa'; ?>.</p></div><?php endif; ?>
    <?php if ($cancellation_email_failed) : ?><div class="notice notice-error"><p>Slanje nije uspelo za <?php echo esc_html($cancellation_email_failed); ?> <?php echo $cancellation_email_failed === 1 ? 'adresu' : 'adresa'; ?>.</p></div><?php endif; ?>
    <?php if ($action_report_notice === 'saved') : ?><div class="notice notice-success is-dismissible"><p>Izveštaj sa akcije je sačuvan.</p></div><?php endif; ?>

    <form id="linktema-calculation-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-base-price="<?php echo esc_attr($base_price); ?>">
        <input type="hidden" name="action" value="linktema_save_calculation">
        <input type="hidden" name="calculation_id" value="<?php echo esc_attr($calculation_id); ?>">
        <?php wp_nonce_field('linktema_save_calculation_' . $calculation_id); ?>

        <div class="linktema-payment-details">
            <div class="linktema-calculation-meta">
                <p class="linktema-own-price-field">
                    <strong>Osnovna cena bez prevoza:</strong> <?php echo esc_html($this->money_label($base_price)); ?> RSD
                    <span class="linktema-help" tabindex="0" data-tooltip="Preuzima se iz polja „Cena bez prevoza” na akciji." aria-label="Pomoć">?</span>
                </p>
                <p class="linktema-own-price-field">
                    <label for="linktema-deposit-amount"><strong>Akontacija (RSD)</strong></label>
                    <span class="linktema-help" tabindex="0" data-tooltip="Ovaj iznos se šalje učesniku klikom na „Pošalji akontaciju”." aria-label="Pomoć">?</span><br>
                    <input id="linktema-deposit-amount" name="deposit_amount" type="number" min="0" step="1" value="<?php echo esc_attr($deposit_amount ?: ''); ?>" placeholder="npr. 5000">
                </p>
                <p class="linktema-cancellation-field">
                    <label><input id="linktema-is-cancelled" type="checkbox" name="is_cancelled" value="1" <?php checked(!empty($calculation->is_cancelled)); ?>> <strong>Otkazano</strong></label>
                </p>
                <p class="linktema-cancellation-field">
                    <label for="linktema-cancellation-reason"><strong>Razlog otkazivanja</strong></label>
                    <span class="linktema-help" tabindex="0" data-tooltip="Obavezno ako je akcija otkazana." aria-label="Pomoć">?</span><br>
                    <input id="linktema-cancellation-reason" name="cancellation_reason" type="text" value="<?php echo esc_attr($calculation->cancellation_reason ?? ''); ?>" placeholder="npr. vreme, nedovoljno prijava">
                </p>
            </div>
            <details class="linktema-transport-costs" open>
                <summary>Troškovi prevoza</summary>
                <input type="hidden" name="transport_type" id="linktema-transport-type" value="<?php echo esc_attr($transport['type']); ?>">
                <div class="linktema-calculation-tabs linktema-transport-tabs" role="tablist" aria-label="Vrsta prevoza">
                    <?php foreach (self::TRANSPORT_TYPES as $type => $label) :
                        $active = $transport['type'] === $type;
                        ?>
                        <button type="button" role="tab" id="linktema-transport-tab-<?php echo esc_attr($type); ?>"
                            class="linktema-calculation-tab<?php echo $active ? ' active' : ''; ?>" data-mode="<?php echo esc_attr($type); ?>"
                            aria-selected="<?php echo $active ? 'true' : 'false'; ?>" aria-controls="linktema-transport-panel"
                            tabindex="<?php echo $active ? '0' : '-1'; ?>"><?php echo esc_html($label); ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="linktema-transport-costs-fields" id="linktema-transport-panel" role="tabpanel" aria-labelledby="linktema-transport-tab-<?php echo esc_attr($transport['type']); ?>">
                    <?php
                    $transport_fields = [
                        'estimated_distance' => ['Kilometraža (km)', ['van', 'rental']],
                        'fuel_price' => ['Cena goriva (RSD/l)', ['van', 'rental']],
                        'toll_cost' => ['Putarina (RSD)', ['van', 'rental']],
                        'van_rental_cost' => ['Ukupan najam (RSD)', ['rental']],
                        'flight_ticket_cost' => ['Povratna karta (RSD)', ['flight']],
                        'flight_extra_cost' => ['Dodaci po osobi (RSD)', ['flight']],
                    ];
                    foreach ($transport_fields as $field => [$label, $types]) :
                        $field_id = 'linktema-' . str_replace('_', '-', $field);
                        ?>
                        <p class="linktema-own-price-field" data-transport-types="<?php echo esc_attr(implode(' ', $types)); ?>" <?php if (!in_array($transport['type'], $types, true)) echo 'hidden'; ?>>
                            <label for="<?php echo esc_attr($field_id); ?>"><strong><?php echo esc_html($label); ?></strong></label>
                            <input id="<?php echo esc_attr($field_id); ?>" name="<?php echo esc_attr($field); ?>" type="number" min="0" step="0.01" value="<?php echo esc_attr((float) ($calculation->$field ?? 0) ?: ''); ?>" placeholder="0">
                        </p>
                    <?php endforeach; ?>
                    <p class="linktema-own-price-field linktema-surcharge-field">
                        <label for="linktema-transport-surcharge"><strong>Doplata za prevoz (RSD)</strong></label>
                        <?php
                        $divisor = (int) $settings['van_surcharge_passengers'];
                        $surcharge_help = [
                            'van' => "Kilometraža × cena po km ÷ $divisor (Podešavanja → Prevoz).",
                            'rental' => "(Najam + gorivo + putarina) ÷ $divisor (Podešavanja → Prevoz). Ako najam uključuje gorivo, ostavi kilometražu praznu.",
                            'flight' => 'Povratna karta + dodaci po osobi (npr. prtljag ili transfer).',
                        ];
                        foreach ($surcharge_help as $type => $help) : ?>
                            <span class="linktema-help" tabindex="0" data-transport-types="<?php echo esc_attr($type); ?>" <?php if ($transport['type'] !== $type) echo 'hidden'; ?> data-tooltip="<?php echo esc_attr($help); ?> Važi samo za „Naš“. Doplatu možeš ručno izmeniti." aria-label="<?php echo esc_attr($help); ?>">?</span>
                        <?php endforeach; ?><br>
                        <input id="linktema-transport-surcharge" name="transport_surcharge" type="number" min="0" step="0.01" data-passengers="<?php echo esc_attr($settings['van_surcharge_passengers']); ?>" value="<?php echo esc_attr($transport_surcharge); ?>">
                        <input id="linktema-transport-surcharge-is-manual" name="transport_surcharge_is_manual" type="hidden" value="<?php echo !empty($calculation->transport_surcharge_is_manual) ? '1' : '0'; ?>">
                        <button type="button" class="button-link" id="linktema-auto-surcharge" <?php if (empty($calculation->transport_surcharge_is_manual)) echo 'hidden'; ?>>Vrati automatski obračun</button>
                    </p>
                </div>
                <div class="description linktema-transport-cost-estimate" data-consumption="<?php echo esc_attr((float) $settings['van_consumption']); ?>" data-cost-per-km="<?php echo esc_attr((float) $settings['van_cost_per_km']); ?>">
                    <div><strong>Trošak prevoza:</strong> <span id="linktema-transport-cost-total"><?php echo esc_html($this->money_label($transport['cost'])); ?> RSD</span> <span class="linktema-help" tabindex="0" data-tooltip="Za kombi unesi prosečnu cenu litra za celu rutu. Potrošnja je iz Podešavanja → Prevoz. Na gorivo se dodaju putarina i eventualni najam. Kod aviona se cena po osobi množi brojem putnika sa opcijom „Naš“." aria-label="Pomoć">?</span></div>
                    <div data-transport-types="van" <?php if ($transport['type'] !== 'van') echo 'hidden'; ?>><strong>Puna cena:</strong> <span id="linktema-transport-full-price"><?php echo esc_html($this->money_label($transport['full_price'])); ?> RSD</span> <span class="linktema-help" tabindex="0" data-tooltip="Kilometraža × cena po kilometru iz Podešavanja → Prevoz." aria-label="Pomoć">?</span></div>
                    <div><strong>Prihod od prevoza:</strong> <span id="linktema-transport-revenue"><?php echo esc_html($this->money_label($transport['revenue'])); ?> RSD</span> (Naš: <span id="linktema-van-passengers"><?php echo esc_html($passengers); ?></span>) <span class="linktema-help" tabindex="0" data-tooltip="Doplata po osobi × broj učesnika sa opcijom „Naš“ u tabeli." aria-label="Pomoć">?</span></div>
                    <div><strong>Razlika (profit):</strong> <span id="linktema-transport-profit"><?php echo esc_html(number_format_i18n($transport['profit'], 0)); ?> RSD</span> <span class="linktema-help" tabindex="0" data-tooltip="Prihod od prevoza minus stvarni trošak prevoza." aria-label="Pomoć">?</span></div>
                </div>
            </details>
            <?php if ($ips_qr['image']) : ?>
                <div class="linktema-ips-qr"><img src="data:image/png;base64,<?php echo esc_attr($ips_qr['image']); ?>" alt="NBS IPS QR za akontaciju"></div>
            <?php else : ?>
                <div class="notice notice-error inline linktema-ips-error"><p><strong>NBS IPS QR nije kreiran:</strong> <?php echo esc_html($ips_qr['error'] ?: 'Nedostaje odgovor generatora.'); ?></p></div>
            <?php endif; ?>
        </div>

        <details class="linktema-column-picker">
            <summary>Prikaži kolone</summary>
            <input type="hidden" name="linktema_columns_present" value="1">
            <?php foreach ($column_options as $key => $label) : ?>
                <label><input type="checkbox" name="linktema_columns[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $visible_columns, true)); ?>> <?php echo esc_html($label); ?></label>
            <?php endforeach; ?>
            <p>Izbor se čuva dugmetom „Sačuvaj tabelu“.</p>
        </details>
        <div class="linktema-table-scroll">
            <table class="widefat striped linktema-calculation-table">
                <colgroup>
                    <col class="col-number"><col class="col-first-name"><col class="col-last-name"><col class="col-email"><col class="col-phone"><col class="col-height"><col class="col-weight"><col class="col-transport"><col class="col-price"><col class="col-paid"><col class="col-remaining"><col class="col-note"><col class="col-action"><col class="col-minor">
                </colgroup>
                <thead><tr><th>#</th><th>Ime</th><th>Prezime</th><th>Email</th><th>Telefon</th><th>Visina</th><th>Težina</th><th>Prevoz</th><th>Cena</th><th>Plaćeno</th><th>Ostalo</th><th>Napomena</th><th></th><th title="Kada je čekirano, mejl u redu pripada roditelju ili zakonskom zastupniku.">Maloletan</th></tr></thead>
                <tbody>
                <?php $number = 1; foreach ($registrations as $registration) : ?>
                    <?php
                    $prefix = 'linktema_registrations[' . (int) $registration->id . ']';
                    $row_price = $base_price + ($registration->transport === 'nas_prevoz' ? $transport_surcharge : 0);
                    $delete_url = wp_nonce_url(admin_url('admin-post.php?action=linktema_delete_registration&id=' . (int) $registration->id . '&post_id=' . (int) $calculation->post_id . '&calculation_id=' . (int) $calculation_id), 'linktema_delete_registration_' . (int) $registration->id);
                    $deposit_url = wp_nonce_url(admin_url('admin-post.php?action=linktema_send_deposit&registration_id=' . (int) $registration->id . '&calculation_id=' . (int) $calculation_id), 'linktema_send_deposit_' . (int) $registration->id);
                    $risk_statement_url = wp_nonce_url(admin_url('admin-post.php?action=linktema_send_risk_statement&registration_id=' . (int) $registration->id . '&calculation_id=' . (int) $calculation_id), 'linktema_send_risk_statement_' . (int) $registration->id);
                    $risk_pdf_view_url = wp_nonce_url(admin_url('admin-post.php?action=linktema_view_risk_statement&registration_id=' . (int) $registration->id . '&calculation_id=' . (int) $calculation_id), 'linktema_risk_statement_pdf_' . (int) $registration->id);
                    $risk_pdf_download_url = wp_nonce_url(admin_url('admin-post.php?action=linktema_download_risk_statement&registration_id=' . (int) $registration->id . '&calculation_id=' . (int) $calculation_id), 'linktema_risk_statement_pdf_' . (int) $registration->id);
                    $risk_statement_reset_url = wp_nonce_url(admin_url('admin-post.php?action=linktema_reset_risk_statement&registration_id=' . (int) $registration->id . '&calculation_id=' . (int) $calculation_id), 'linktema_reset_risk_statement_' . (int) $registration->id);
                    ?>
                    <tr>
                        <td><?php echo esc_html($number++); ?></td>
                        <td><input name="<?php echo esc_attr($prefix); ?>[first_name]" value="<?php echo esc_attr($registration->first_name); ?>"></td>
                        <td><input name="<?php echo esc_attr($prefix); ?>[last_name]" value="<?php echo esc_attr($registration->last_name); ?>"></td>
                        <td><input name="<?php echo esc_attr($prefix); ?>[email]" value="<?php echo esc_attr($registration->email); ?>"></td>
                        <td><input name="<?php echo esc_attr($prefix); ?>[phone]" value="<?php echo esc_attr($registration->phone); ?>"></td>
                        <td><input name="<?php echo esc_attr($prefix); ?>[height]" value="<?php echo esc_attr($registration->height ?? ''); ?>" placeholder="cm"></td><td><input name="<?php echo esc_attr($prefix); ?>[weight]" value="<?php echo esc_attr($registration->weight ?? ''); ?>" placeholder="kg"></td>
                        <td><select class="linktema-transport" name="<?php echo esc_attr($prefix); ?>[transport]"><option value="sopstveni_prevoz" <?php selected($registration->transport, 'sopstveni_prevoz'); ?>>Sopstveni</option><option value="nas_prevoz" <?php selected($registration->transport, 'nas_prevoz'); ?>>Naš</option></select></td>
                        <td class="linktema-row-price"><?php echo esc_html($this->money_label($row_price)); ?> RSD</td>
                        <td><input class="linktema-paid" name="<?php echo esc_attr($prefix); ?>[paid]" type="number" min="0" value="<?php echo esc_attr($registration->paid); ?>"></td>
                        <td class="linktema-row-remaining"><?php echo esc_html($this->money_label($row_price - $registration->paid)); ?> RSD</td>
                        <td><input name="<?php echo esc_attr($prefix); ?>[participant_note]" value="<?php echo esc_attr($registration->participant_note ?? ''); ?>" placeholder="Napomena"></td>
                        <td class="linktema-row-actions">
                            <?php if ($registration->email) : ?>
                                <?php if (!empty($registration->deposit_sent_at)) : ?><span class="linktema-deposit-sent" title="Akontacija poslata"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span></span><a class="linktema-send-deposit linktema-send-again" href="<?php echo esc_url($deposit_url); ?>" aria-label="Pošalji akontaciju ponovo" title="Pošalji akontaciju ponovo"><span class="dashicons dashicons-update" aria-hidden="true"></span></a><?php else : ?><a class="linktema-send-deposit" href="<?php echo esc_url($deposit_url); ?>" aria-label="Pošalji akontaciju" title="Pošalji akontaciju"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span></a><?php endif; ?>
                                <?php if (!empty($registration->risk_statement_accepted_at)) : ?>
                                    <button type="button" class="linktema-risk-sent linktema-open-risk-pdf" data-view-url="<?php echo esc_url($risk_pdf_view_url); ?>" data-download-url="<?php echo esc_url($risk_pdf_download_url); ?>" data-resend-url="<?php echo esc_url($risk_statement_url); ?>" data-reset-url="<?php echo esc_url($risk_statement_reset_url); ?>" title="Izjava o rizicima prihvaćena — otvori PDF"><span class="dashicons dashicons-media-document" aria-hidden="true"></span></button>
                                <?php elseif (!empty($registration->risk_statement_sent_at)) : ?>
                                    <span class="linktema-risk-pending" title="Link za izjavu je poslat; čeka se prihvatanje"><span class="dashicons dashicons-clock" aria-hidden="true"></span></span><a class="linktema-send-risk linktema-send-again" href="<?php echo esc_url($risk_statement_url); ?>" aria-label="Pošalji link za izjavu ponovo" title="Pošalji link za izjavu ponovo"><span class="dashicons dashicons-update" aria-hidden="true"></span></a>
                                <?php else : ?>
                                    <a class="linktema-send-risk" href="<?php echo esc_url($risk_statement_url); ?>" aria-label="Pošalji izjavu o rizicima" title="Pošalji izjavu o rizicima"><span class="dashicons dashicons-media-document" aria-hidden="true"></span></a>
                                <?php endif; ?>
                            <?php endif; ?>
                            <a class="linktema-delete-row" href="<?php echo esc_url($delete_url); ?>" aria-label="Obriši učesnika" title="Obriši učesnika" onclick="return confirm('Obrisati ovog učesnika?');">×</a>
                        </td>
                        <td class="linktema-minor-cell" title="Mejl u ovom redu pripada roditelju ili zakonskom zastupniku."><input type="hidden" name="<?php echo esc_attr($prefix); ?>[is_minor]" value="<?php echo !empty($registration->risk_statement_accepted_at) && !empty($registration->risk_is_minor) ? '1' : '0'; ?>"><input class="linktema-minor-checkbox" type="checkbox" name="<?php echo esc_attr($prefix); ?>[is_minor]" value="1" <?php checked(!empty($registration->risk_is_minor)); ?><?php disabled(!empty($registration->risk_statement_accepted_at)); ?> aria-label="Učesnik je maloletan"></td>
                    </tr>
                <?php endforeach; ?>
                    <tr class="linktema-new-row"><td>+</td><td><input name="linktema_new_registration[first_name]" placeholder="Novo ime"></td><td><input name="linktema_new_registration[last_name]" placeholder="Novo prezime"></td><td><input name="linktema_new_registration[email]" placeholder="Email roditelja ako je učesnik maloletan"></td><td><input name="linktema_new_registration[phone]" placeholder="Telefon"></td><td><input name="linktema_new_registration[height]" placeholder="cm"></td><td><input name="linktema_new_registration[weight]" placeholder="kg"></td><td><select class="linktema-transport" name="linktema_new_registration[transport]"><option value="sopstveni_prevoz">Sopstveni</option><option value="nas_prevoz">Naš</option></select></td><td class="linktema-row-price"><?php echo esc_html($this->money_label($base_price)); ?> RSD</td><td><input class="linktema-paid" name="linktema_new_registration[paid]" type="number" min="0"></td><td class="linktema-row-remaining">—</td><td><input name="linktema_new_registration[participant_note]" placeholder="Napomena"></td><td>Novi</td><td class="linktema-minor-cell" title="Mejl u ovom redu pripada roditelju ili zakonskom zastupniku."><input type="hidden" name="linktema_new_registration[is_minor]" value="0"><input class="linktema-minor-checkbox" type="checkbox" name="linktema_new_registration[is_minor]" value="1" aria-label="Učesnik je maloletan"></td></tr>
                </tbody>
            </table>
        </div>
        <div class="linktema-calculation-summary" style="margin-left:<?php echo esc_attr($summary_offset); ?>;"><strong><span id="linktema-total-price"><?php echo esc_html($this->money_label($total_price)); ?> RSD</span></strong></div>
        <p class="submit linktema-calculation-actions">
            <span><button class="button button-primary" type="submit">Sačuvaj tabelu</button> <a class="button" href="<?php echo esc_url($export_url); ?>">Export to CSV</a></span>
            <span class="linktema-calculation-email-actions">
                <?php $show_cancellation_email_button = !empty($calculation->is_cancelled) && trim((string) ($calculation->cancellation_reason ?? '')) !== ''; ?>
                <button type="button" id="linktema-open-action-report" class="button">Generisi izveštaj sa akcije</button>
                <button type="button" id="linktema-open-cancellation-email" class="button" data-has-recipients="<?php echo $cancellation_email_recipient_count ? '1' : '0'; ?>" title="Primalaca sa mejlom: <?php echo esc_attr($cancellation_email_recipient_count); ?>"<?php echo $show_cancellation_email_button ? '' : ' hidden'; ?><?php disabled($cancellation_email_recipient_count === 0); ?>>Pošalji email o otkazivanju</button>
                <button type="button" id="linktema-open-trip-info" class="button button-primary" title="Primalaca sa mejlom: <?php echo esc_attr($trip_info_recipient_count); ?>"<?php disabled($trip_info_recipient_count === 0); ?>>Pošalji email info pred put</button>
            </span>
        </p>
    </form>

    <div id="linktema-risk-pdf-modal" class="linktema-modal" hidden>
        <div class="linktema-modal-backdrop" data-linktema-close-risk-pdf></div>
        <div class="linktema-modal-dialog linktema-risk-pdf-dialog" role="dialog" aria-modal="true" aria-labelledby="linktema-risk-pdf-title">
            <button type="button" class="linktema-modal-close" aria-label="Zatvori" data-linktema-close-risk-pdf>×</button>
            <h2 id="linktema-risk-pdf-title">Prihvaćena izjava o rizicima</h2>
            <iframe id="linktema-risk-pdf-preview" title="Pregled PDF izjave"></iframe>
            <p class="submit"><a id="linktema-risk-pdf-download" class="button button-primary" href="#">Preuzmi PDF</a> <a id="linktema-risk-pdf-resend" class="button" href="#">Pošalji PDF ponovo</a> <a id="linktema-risk-form-reset" class="button" href="#" onclick="return confirm('Ovo poništava prihvaćenu izjavu i šalje učesniku novu praznu formu. Nastaviti?');">Pošalji novu formu</a> <button type="button" class="button" data-linktema-close-risk-pdf>Zatvori</button></p>
        </div>
    </div>

    <div id="linktema-trip-info-modal" class="linktema-modal" hidden>
        <div class="linktema-modal-backdrop" data-linktema-close-modal></div>
        <div class="linktema-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="linktema-trip-info-title">
            <button type="button" class="linktema-modal-close" aria-label="Zatvori" data-linktema-close-modal>×</button>
            <h2 id="linktema-trip-info-title">Trip information</h2>
            <p>Select recipients for this email.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-trip-info-mode="send" onsubmit="return this.dataset.tripInfoMode === 'save' || confirm('Send trip information to ' + this.querySelectorAll('input[name=\"trip_info_recipients[]\"]:checked').length + ' selected recipients?');">
                <input type="hidden" name="action" value="linktema_send_trip_info">
                <input type="hidden" name="calculation_id" value="<?php echo esc_attr($calculation_id); ?>">
                <?php wp_nonce_field('linktema_send_trip_info_' . $calculation_id); ?>
                <div class="linktema-trip-info-recipients">
                    <strong>Recipients</strong>
                    <?php if ($trip_info_recipients) : ?>
                        <ul>
                            <?php foreach ($trip_info_recipients as $recipient) : ?>
                                <li><label><input type="checkbox" name="trip_info_recipients[]" value="<?php echo esc_attr($recipient['email']); ?>" checked> <?php echo esc_html($recipient['name']); ?> — <?php echo esc_html($recipient['email']); ?></label></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else : ?>
                        <p>No email addresses found in this calculation.</p>
                    <?php endif; ?>
                </div>
                <p><label for="linktema-trip-info-subject"><strong>Subject</strong></label><br><input class="regular-text" id="linktema-trip-info-subject" name="trip_info_subject" value="<?php echo esc_attr($trip_info['subject']); ?>" required></p>
                <p><label for="linktema-trip-info-body"><strong>Email text</strong></label><br><textarea class="large-text" rows="20" id="linktema-trip-info-body" name="trip_info_body" required><?php echo esc_textarea($trip_info['body']); ?></textarea></p>
                <p class="submit"><button type="submit" class="button" name="trip_info_mode" value="save" onclick="this.form.dataset.tripInfoMode='save';">Save</button> <button type="submit" class="button button-primary" id="linktema-send-trip-info" name="trip_info_mode" value="send" onclick="this.form.dataset.tripInfoMode='send';">Send to <?php echo esc_html($trip_info_recipient_count); ?> recipients</button> <button type="button" class="button" data-linktema-close-modal>Cancel</button></p>
            </form>
        </div>
    </div>

    <div id="linktema-cancellation-email-modal" class="linktema-modal" hidden>
        <div class="linktema-modal-backdrop" data-linktema-close-modal></div>
        <div class="linktema-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="linktema-cancellation-email-title">
            <button type="button" class="linktema-modal-close" aria-label="Zatvori" data-linktema-close-modal>×</button>
            <h2 id="linktema-cancellation-email-title">Cancellation email</h2>
            <p>This email will be sent individually to <?php echo esc_html($cancellation_email_recipient_count); ?> recipients with an email address.</p>
            <div class="linktema-trip-info-recipients">
                <strong>Recipients</strong>
                <?php if ($cancellation_email_recipients) : ?>
                    <ul>
                        <?php foreach ($cancellation_email_recipients as $recipient) : ?>
                            <li><?php echo esc_html($recipient['name']); ?> — <a href="mailto:<?php echo esc_attr($recipient['email']); ?>"><?php echo esc_html($recipient['email']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else : ?>
                    <p>No email addresses found in this calculation.</p>
                <?php endif; ?>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-cancellation-email-mode="send" onsubmit="return this.dataset.cancellationEmailMode === 'save' || confirm('Send cancellation email to <?php echo esc_js($cancellation_email_recipient_count); ?> recipients?');">
                <input type="hidden" name="action" value="linktema_send_cancellation_email">
                <input type="hidden" name="calculation_id" value="<?php echo esc_attr($calculation_id); ?>">
                <input type="hidden" id="linktema-cancellation-email-is-cancelled" name="cancellation_is_cancelled" value="<?php echo !empty($calculation->is_cancelled) ? '1' : '0'; ?>">
                <input type="hidden" id="linktema-cancellation-email-reason" name="cancellation_reason" value="<?php echo esc_attr($calculation->cancellation_reason ?? ''); ?>">
                <?php wp_nonce_field('linktema_send_cancellation_email_' . $calculation_id); ?>
                <p><label for="linktema-cancellation-email-subject"><strong>Subject</strong></label><br><input class="regular-text" id="linktema-cancellation-email-subject" name="cancellation_email_subject" value="<?php echo esc_attr($cancellation_email['subject']); ?>" required></p>
                <p><label for="linktema-cancellation-email-body"><strong>Email text</strong></label><br><textarea class="large-text" rows="20" id="linktema-cancellation-email-body" name="cancellation_email_body" required><?php echo esc_textarea($cancellation_email['body']); ?></textarea></p>
                <p class="submit"><button type="submit" class="button" name="cancellation_email_mode" value="save" onclick="this.form.dataset.cancellationEmailMode='save';">Save</button> <button type="submit" class="button button-primary" name="cancellation_email_mode" value="send" onclick="this.form.dataset.cancellationEmailMode='send';">Send to <?php echo esc_html($cancellation_email_recipient_count); ?> recipients</button> <button type="button" class="button" data-linktema-close-modal>Cancel</button></p>
            </form>
        </div>
    </div>

    <div id="linktema-action-report-modal" class="linktema-modal" hidden>
        <div class="linktema-modal-backdrop" data-linktema-close-modal></div>
        <div class="linktema-modal-dialog linktema-action-report-dialog" role="dialog" aria-modal="true" aria-labelledby="linktema-action-report-title">
            <button type="button" class="linktema-modal-close" aria-label="Zatvori" data-linktema-close-modal>×</button>
            <h2 id="linktema-action-report-title">Izveštaj sa akcije</h2>
            <p>Polja su unapred popunjena iz akcije i kalkulacije. Po potrebi ih izmeni pre čuvanja.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="linktema_save_action_report">
                <input type="hidden" name="calculation_id" value="<?php echo esc_attr($calculation_id); ?>">
                <?php wp_nonce_field('linktema_save_action_report_' . $calculation_id); ?>

                <div class="linktema-report-fields">
                    <p><label for="linktema-report-mountain"><strong>Planina</strong></label><input id="linktema-report-mountain" name="action_report[mountain]" value="<?php echo esc_attr($action_report['mountain']); ?>"></p>
                    <p><label for="linktema-report-dates"><strong>Datumi i vremena</strong></label><input id="linktema-report-dates" name="action_report[dates]" value="<?php echo esc_attr($action_report['dates']); ?>"></p>
                    <p class="linktema-report-full"><label for="linktema-report-action-name"><strong>Naziv akcije</strong></label><input id="linktema-report-action-name" name="action_report[action_name]" value="<?php echo esc_attr($action_report['action_name']); ?>"></p>
                    <p><label for="linktema-report-departure"><strong>Polazak</strong></label><input id="linktema-report-departure" name="action_report[departure]" value="<?php echo esc_attr($action_report['departure']); ?>" placeholder="npr. 16:00"></p>
                    <p><label for="linktema-report-return"><strong>Povratak</strong></label><input id="linktema-report-return" name="action_report[return]" value="<?php echo esc_attr($action_report['return']); ?>" placeholder="npr. 20:00"></p>
                    <p><label for="linktema-report-max-altitude"><strong>Maksimalna dostignuta visina</strong></label><input id="linktema-report-max-altitude" name="action_report[max_altitude]" value="<?php echo esc_attr($action_report['max_altitude']); ?>" placeholder="m"></p>
                    <p><label for="linktema-report-ascent"><strong>Ukupna visinska razlika u usponu</strong></label><input id="linktema-report-ascent" name="action_report[ascent]" value="<?php echo esc_attr($action_report['ascent']); ?>" placeholder="m"></p>
                    <p><label for="linktema-report-descent"><strong>Ukupna visinska razlika u spuštanju</strong></label><input id="linktema-report-descent" name="action_report[descent]" value="<?php echo esc_attr($action_report['descent']); ?>" placeholder="m"></p>
                    <p><label for="linktema-report-distance"><strong>Ukupni pređeni put peške</strong></label><input id="linktema-report-distance" name="action_report[distance]" value="<?php echo esc_attr($action_report['distance']); ?>" placeholder="km"></p>
                    <p><label for="linktema-report-participants"><strong>Broj učesnika</strong></label><input id="linktema-report-participants" name="action_report[participants]" type="number" min="0" value="<?php echo esc_attr($action_report['participants']); ?>"></p>
                    <p><label for="linktema-report-same-actions"><strong>Broj istih akcija u godini</strong></label><input id="linktema-report-same-actions" name="action_report[same_actions]" type="number" min="0" value="<?php echo esc_attr($action_report['same_actions']); ?>"></p>
                    <p class="linktema-report-full"><label for="linktema-report-description"><strong>Kratak opis ture</strong></label><textarea id="linktema-report-description" class="large-text" name="action_report[description]" rows="9"><?php echo esc_textarea($action_report['description']); ?></textarea></p>
                </div>
                <p class="submit"><button type="submit" class="button button-primary">Save</button> <button type="button" class="button" id="linktema-print-action-report">Štampaj / sačuvaj kao PDF</button> <button type="button" class="button" data-linktema-close-modal>Cancel</button></p>
            </form>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var cancelledCheckbox = document.getElementById('linktema-is-cancelled');
        var cancellationReasonInput = document.getElementById('linktema-cancellation-reason');
        var cancellationEmailButton = document.getElementById('linktema-open-cancellation-email');
        var cancellationEmailIsCancelled = document.getElementById('linktema-cancellation-email-is-cancelled');
        var cancellationEmailReason = document.getElementById('linktema-cancellation-email-reason');
        function syncCancellationEmailState() {
            var ready = !!(cancelledCheckbox && cancelledCheckbox.checked && cancellationReasonInput && cancellationReasonInput.value.trim());
            if (cancellationEmailButton) {
                cancellationEmailButton.hidden = !ready;
                cancellationEmailButton.disabled = !ready || cancellationEmailButton.dataset.hasRecipients !== '1';
            }
            if (cancellationEmailIsCancelled) cancellationEmailIsCancelled.value = cancelledCheckbox && cancelledCheckbox.checked ? '1' : '0';
            if (cancellationEmailReason) cancellationEmailReason.value = cancellationReasonInput ? cancellationReasonInput.value : '';
        }
        if (cancelledCheckbox) cancelledCheckbox.addEventListener('change', syncCancellationEmailState);
        if (cancellationReasonInput) cancellationReasonInput.addEventListener('input', syncCancellationEmailState);
        syncCancellationEmailState();

        var tripInfoForm = document.querySelector('[data-trip-info-mode]');
        var tripInfoSendButton = document.getElementById('linktema-send-trip-info');
        function syncTripInfoRecipients() {
            if (!tripInfoForm || !tripInfoSendButton) return;
            var count = tripInfoForm.querySelectorAll('input[name="trip_info_recipients[]"]:checked').length;
            tripInfoSendButton.textContent = 'Send to ' + count + ' recipients';
            tripInfoSendButton.disabled = count === 0;
        }
        if (tripInfoForm) {
            tripInfoForm.querySelectorAll('input[name="trip_info_recipients[]"]').forEach(function (checkbox) {
                checkbox.addEventListener('change', syncTripInfoRecipients);
            });
            syncTripInfoRecipients();
        }

        function setupModal(modalId, buttonId, onOpen) {
            var modal = document.getElementById(modalId);
            var open = document.getElementById(buttonId);
            if (!modal || !open) return;
            function closeModal() { modal.hidden = true; }
            open.addEventListener('click', function () { if (onOpen) onOpen(); modal.hidden = false; });
            modal.querySelectorAll('[data-linktema-close-modal]').forEach(function (element) { element.addEventListener('click', closeModal); });
            document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !modal.hidden) closeModal(); });
        }
        setupModal('linktema-trip-info-modal', 'linktema-open-trip-info');
        setupModal('linktema-cancellation-email-modal', 'linktema-open-cancellation-email', syncCancellationEmailState);
        setupModal('linktema-action-report-modal', 'linktema-open-action-report');

        var riskPdfModal = document.getElementById('linktema-risk-pdf-modal');
        var riskPdfPreview = document.getElementById('linktema-risk-pdf-preview');
        var riskPdfDownload = document.getElementById('linktema-risk-pdf-download');
        var riskPdfResend = document.getElementById('linktema-risk-pdf-resend');
        var riskFormReset = document.getElementById('linktema-risk-form-reset');
        function closeRiskPdfModal() {
            if (!riskPdfModal) return;
            riskPdfModal.hidden = true;
            if (riskPdfPreview) riskPdfPreview.removeAttribute('src');
        }
        document.querySelectorAll('.linktema-open-risk-pdf').forEach(function (button) {
            button.addEventListener('click', function () {
                if (!riskPdfModal || !riskPdfPreview || !riskPdfDownload || !riskPdfResend || !riskFormReset) return;
                riskPdfPreview.src = button.dataset.viewUrl;
                riskPdfDownload.href = button.dataset.downloadUrl;
                riskPdfResend.href = button.dataset.resendUrl;
                riskFormReset.href = button.dataset.resetUrl;
                riskPdfModal.hidden = false;
            });
        });
        if (riskPdfModal) {
            riskPdfModal.querySelectorAll('[data-linktema-close-risk-pdf]').forEach(function (element) { element.addEventListener('click', closeRiskPdfModal); });
            document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !riskPdfModal.hidden) closeRiskPdfModal(); });
        }

        var printReportButton = document.getElementById('linktema-print-action-report');
        if (printReportButton) {
            printReportButton.addEventListener('click', function () {
                var value = function (id) {
                    var field = document.getElementById(id);
                    return field ? field.value.trim() : '';
                };
                var escapeHtml = function (text) {
                    var element = document.createElement('div');
                    element.textContent = text || '—';
                    return element.innerHTML;
                };
                var multiline = function (text) {
                    return escapeHtml(text).replace(/\r?\n/g, '<br>');
                };
                var report = {
                    mountain: value('linktema-report-mountain'),
                    dates: value('linktema-report-dates'),
                    actionName: value('linktema-report-action-name'),
                    departure: value('linktema-report-departure'),
                    returnTime: value('linktema-report-return'),
                    maxAltitude: value('linktema-report-max-altitude'),
                    ascent: value('linktema-report-ascent'),
                    descent: value('linktema-report-descent'),
                    distance: value('linktema-report-distance'),
                    participants: value('linktema-report-participants'),
                    sameActions: value('linktema-report-same-actions'),
                    description: value('linktema-report-description')
                };
                var printWindow = window.open('', '_blank');
                if (!printWindow) {
                    window.alert('Browser je blokirao prozor za štampu. Dozvoli pop-up prozore i pokušaj ponovo.');
                    return;
                }
                var title = report.actionName || 'Izveštaj sa akcije';
                var logoUrl = <?php echo wp_json_encode(get_stylesheet_directory_uri() . '/assets/logo.png'); ?>;
                var guideName = <?php echo wp_json_encode($report_guide_name); ?>;
                var guideMembershipNumber = <?php echo wp_json_encode($report_guide_membership_number); ?>;
                printWindow.document.open();
                printWindow.document.write('<!doctype html><html lang="sr"><head><meta charset="utf-8"><title>' + escapeHtml(title) + '</title><style>' +
                    '@page{size:A4;margin:14mm 16mm}*{box-sizing:border-box}body{margin:0;color:#111;font-family:Arial,sans-serif;font-size:11pt;line-height:1.25}.report{width:100%}.report-header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px}.club{font-size:10pt}.club strong{display:block;margin-bottom:12px}.club p{margin:0}.logo{width:135px;height:auto;object-fit:contain}.report-title{text-align:center;margin:18px 0 28px;font-size:14pt;font-weight:700;text-decoration:underline}.summary{width:100%;border-collapse:collapse;margin-bottom:15px}.summary td{border:1px solid #555;padding:5px 9px;vertical-align:top}.summary .two-col{width:50%}.summary .label{display:inline-block;min-width:145px}.metric{width:52%}.section-title{margin:20px 0 10px;font-size:12pt;font-weight:700;font-style:italic;text-decoration:underline}.description{min-height:245px;white-space:normal}.footer{margin-top:42px;border:1px solid #555}.footer-note{padding:6px 10px;border-bottom:1px solid #555;font-size:9pt;font-style:italic;font-weight:700}.signatures{display:grid;grid-template-columns:1fr 1.5fr .8fr}.signatures div{min-height:43px;padding:5px 8px;border-right:1px solid #555;text-align:center}.signatures div:last-child{border-right:0}@media print{body{-webkit-print-color-adjust:exact;print-color-adjust:exact}}</style></head><body><main class="report">' +
                    '<header class="report-header"><div class="club"><strong>PK „Extreme Summit Team“ Beograd</strong><p>Ljubinke Bobić 6, 11070 Beograd</p><p>PIB: 103981141</p><p>mail: office@extremesummitteam.com</p><p>TR: 160-005400041303-57</p></div><img class="logo" src="' + escapeHtml(logoUrl) + '" alt="EST"></header>' +
                    '<h1 class="report-title">IZVEŠTAJ SA AKCIJE</h1>' +
                    '<table class="summary"><tr><td class="two-col"><span class="label">Planina:</span> ' + escapeHtml(report.mountain) + '<br><br><span class="label">Naziv akcije:</span> ' + escapeHtml(report.actionName) + '</td><td class="two-col"><span class="label">Datumi i vremena:</span> ' + escapeHtml(report.dates) + '<br><span class="label">Polaska:</span> ' + escapeHtml(report.departure) + '<br><span class="label">Povratka:</span> ' + escapeHtml(report.returnTime) + '</td></tr>' +
                    '<tr><td class="metric">Maksimalna dostignuta visina</td><td>' + escapeHtml(report.maxAltitude) + '</td></tr><tr><td class="metric">Ukupna visinska razlika u usponu</td><td>' + escapeHtml(report.ascent) + '</td></tr><tr><td class="metric">Ukupna visinska razlika u spuštanju</td><td>' + escapeHtml(report.descent) + '</td></tr><tr><td class="metric">Ukupni pređeni put peške</td><td>' + escapeHtml(report.distance) + '</td></tr><tr><td class="metric">Broj učesnika</td><td>' + escapeHtml(report.participants) + '</td></tr><tr><td class="metric">Ukupan broj izvedenih istih akcija u toku godine</td><td>' + escapeHtml(report.sameActions) + '</td></tr></table>' +
                    '<h2 class="section-title">KRATAK OPIS TURE</h2><div class="description">' + multiline(report.description) + '</div>' +
                    '<footer class="footer"><div class="footer-note">Napomena: Izveštaj popunjava vodič u 2 primerka.<br>&nbsp;&nbsp;&nbsp;&nbsp;Jedan zadržava za sebe, a drugi predaje klubu.</div><div class="signatures"><div>Overava klub</div><div>Potpis vodiča<br><strong>' + escapeHtml(guideName) + '</strong></div><div>Matični broj<br><strong>' + escapeHtml(guideMembershipNumber) + '</strong></div></div></footer>' +
                    '</main><script>window.onload=function(){window.focus();window.print();};<\/script></body></html>');
                printWindow.document.close();
            });
        }
    });
    </script>
</div>
