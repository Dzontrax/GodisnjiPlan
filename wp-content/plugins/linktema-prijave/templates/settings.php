<?php defined('ABSPATH') || exit; ?>
<div class="wrap linktema-settings-page">
    <h1>Podešavanja prijava</h1>
    <?php if ($notice === 'saved') : ?><div class="notice notice-success is-dismissible"><p>Podešavanja su sačuvana.</p></div><?php endif; ?>
    <?php if ($notice === 'test-sent') : ?><div class="notice notice-success is-dismissible"><p>WordPress je predao probni mejl serveru. Proveri Inbox i Spam.</p></div><?php endif; ?>
    <?php if ($notice === 'test-failed') : ?><div class="notice notice-error"><p>WordPress nije uspeo da pošalje probni mejl.</p></div><?php endif; ?>
    <?php if ($notice === 'missing-email') : ?><div class="notice notice-error"><p>Prvo unesi mejl za obaveštenja.</p></div><?php endif; ?>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="linktema_save_email_settings">
        <input type="hidden" name="linktema_settings_tab" value="<?php echo esc_attr($settings_tab); ?>">
        <?php wp_nonce_field('linktema_save_email_settings'); ?>
        <h2 class="nav-tab-wrapper" role="tablist">
            <button type="button" class="nav-tab linktema-settings-tab <?php echo $settings_tab === 'email' ? 'nav-tab-active' : ''; ?>" data-tab="email" data-target="linktema-settings-email" role="tab" aria-selected="<?php echo $settings_tab === 'email' ? 'true' : 'false'; ?>">Mejl i uplate</button>
            <button type="button" class="nav-tab linktema-settings-tab <?php echo $settings_tab === 'transport' ? 'nav-tab-active' : ''; ?>" data-tab="transport" data-target="linktema-settings-van" role="tab" aria-selected="<?php echo $settings_tab === 'transport' ? 'true' : 'false'; ?>">Prevoz</button>
        </h2>
        <div id="linktema-settings-email" class="linktema-settings-panel" role="tabpanel"<?php echo $settings_tab === 'transport' ? ' hidden' : ''; ?>>
        <table class="form-table" role="presentation">
            <tr><th><label for="notification_email">Mejl za nove prijave</label></th><td><input class="regular-text" id="notification_email" name="linktema_email_settings[notification_email]" type="email" value="<?php echo esc_attr($settings['notification_email']); ?>"><p class="description">Na ovaj mejl stiže obaveštenje o svakoj novoj prijavi.</p></td></tr>
            <tr>
                <th><label for="plan_pdf_email">Mejl za slanje plana (PDF)</label></th>
                <td><input class="regular-text" id="plan_pdf_email" name="linktema_email_settings[plan_pdf_email]" type="email" value="<?php echo esc_attr($settings['plan_pdf_email']); ?>">
                    <p class="description">Podrazumevana adresa primaoca. Možeš je promeniti u postu za pojedinačno slanje.</p>
                </td>
            </tr>
            <tr><th><label for="recipient_name">Primalac uplate</label></th><td><input class="regular-text" id="recipient_name" name="linktema_email_settings[recipient_name]" value="<?php echo esc_attr($settings['recipient_name']); ?>"></td></tr>
            <tr><th><label for="account_number">Broj tekućeg računa</label></th><td><input class="regular-text" id="account_number" name="linktema_email_settings[account_number]" value="<?php echo esc_attr($settings['account_number']); ?>"></td></tr>
            <tr><th><label for="exchange_rate">Kurs EUR</label></th><td><input id="exchange_rate" name="linktema_email_settings[exchange_rate]" type="number" min="0.01" step="0.01" value="<?php echo esc_attr($settings['exchange_rate']); ?>"> RSD<p class="description">Koristi se za preračunavanje cene akcije iz EUR u RSD.</p></td></tr>
            <tr><th><label for="deposit_amount">Podrazumevana akontacija</label></th><td><input id="deposit_amount" name="linktema_email_settings[deposit_amount]" type="number" min="0" step="1" value="<?php echo esc_attr($settings['deposit_amount'] ?: ''); ?>"> RSD</td></tr>
            <tr><th><label for="payment_code">Šifra plaćanja</label></th><td><input id="payment_code" name="linktema_email_settings[payment_code]" inputmode="numeric" maxlength="3" value="<?php echo esc_attr($settings['payment_code']); ?>"><p class="description">Koristi se za IPS QR kod. Podrazumevano: 289.</p></td></tr>
            <tr><th><label for="sender_name">Naziv pošiljaoca</label></th><td><input class="regular-text" id="sender_name" name="linktema_email_settings[sender_name]" value="<?php echo esc_attr($settings['sender_name']); ?>"></td></tr>
            <tr><th><label for="confirmation_text">Poruka učesniku</label></th><td><textarea class="large-text" rows="3" id="confirmation_text" name="linktema_email_settings[confirmation_text]"><?php echo esc_textarea($settings['confirmation_text']); ?></textarea></td></tr>
            <tr><th><label for="contact_phone">Kontakt telefon</label></th><td><input class="regular-text" id="contact_phone" name="linktema_email_settings[contact_phone]" value="<?php echo esc_attr($settings['contact_phone']); ?>"></td></tr>
        </table>
        </div>
        <div id="linktema-settings-van" class="linktema-settings-panel" role="tabpanel"<?php echo $settings_tab === 'transport' ? '' : ' hidden'; ?>>
        <table class="form-table" role="presentation">
            <tr><th><label for="van_passenger_seats">Mesta za učesnike</label></th><td><input id="van_passenger_seats" name="linktema_email_settings[van_passenger_seats]" type="number" min="1" max="<?php echo self::MAX_VAN_PASSENGERS; ?>" step="1" value="<?php echo esc_attr($settings['van_passenger_seats']); ?>"><p class="description">Broj mesta bez vodiča. Koristi se za prikaz slobodnih mesta u kalkulaciji.</p></td></tr>
            <tr>
                <th><label for="van_surcharge_passengers">Broj osoba za obračun doplate</label></th>
                <td>
                    <input id="van_surcharge_passengers" name="linktema_email_settings[van_surcharge_passengers]" type="number" min="1" step="1" required value="<?php echo esc_attr($settings['van_surcharge_passengers']); ?>">
                    <p class="description">Puna cena prevoza deli se ovim brojem. Prihod se računa prema stvarnom broju učesnika koji koriste naš prevoz.</p>
                </td>
            </tr>
            <tr><th><label for="van_consumption">Potrošnja</label></th><td><input id="van_consumption" name="linktema_email_settings[van_consumption]" type="number" min="0" step="0.1" value="<?php echo esc_attr($settings['van_consumption'] ?: ''); ?>"> l / 100 km</td></tr>
            <tr><th><label for="fuel_price">Cena goriva</label></th><td><input id="fuel_price" name="linktema_email_settings[fuel_price]" type="number" min="0" step="0.01" value="<?php echo esc_attr($settings['fuel_price'] ?: ''); ?>"> RSD / l</td></tr>
            <tr><th><label for="van_cost_per_km">Cena po kilometru</label></th><td><input id="van_cost_per_km" name="linktema_email_settings[van_cost_per_km]" type="number" min="0" step="0.01" value="<?php echo esc_attr($settings['van_cost_per_km'] ?: ''); ?>"> RSD / km<p class="description">Trošak po kilometru koji želiš da koristiš u budućoj kalkulaciji prevoza.</p></td></tr>
        </table>
        </div>
        <?php submit_button('Sačuvaj podešavanja'); ?>
    </form>

    <div id="linktema-settings-test-email"<?php echo $settings_tab === 'transport' ? ' hidden' : ''; ?>>
        <hr>
        <h2>Proba slanja mejla</h2>
        <p>Test se šalje na mejl za nove prijave iznad.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="linktema_send_test_email">
            <?php wp_nonce_field('linktema_send_test_email'); ?>
            <?php submit_button('Pošalji probni mejl', 'secondary', 'submit', false); ?>
        </form>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.linktema-settings-tab').forEach(function (tab) {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.linktema-settings-tab').forEach(function (item) {
                    item.classList.remove('nav-tab-active');
                    item.setAttribute('aria-selected', 'false');
                });
                document.querySelectorAll('.linktema-settings-panel').forEach(function (panel) { panel.hidden = true; });
                tab.classList.add('nav-tab-active');
                tab.setAttribute('aria-selected', 'true');
                document.getElementById(tab.dataset.target).hidden = false;
                var tabInput = document.querySelector('input[name="linktema_settings_tab"]');
                if (tabInput) tabInput.value = tab.dataset.tab;
                var testEmail = document.getElementById('linktema-settings-test-email');
                if (testEmail) testEmail.hidden = tab.dataset.tab !== 'email';
            });
        });
    });
    </script>
</div>
