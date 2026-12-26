<?php defined('ABSPATH') || exit; ?>
<!doctype html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Izjava o rizicima</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1f3; color: #1d2327; font-family: Arial, sans-serif; line-height: 1.5; }
        .risk-page { width: min(850px, calc(100% - 28px)); margin: 28px auto; padding: clamp(24px, 6vw, 64px); background: #fff; box-shadow: 0 2px 16px rgba(0,0,0,.12); }
        .risk-club { margin: 0 0 26px; text-align: center; font-size: 14px; font-weight: 700; }
        h1 { margin: 0 0 24px; text-align: center; font-size: clamp(19px, 4vw, 26px); line-height: 1.2; }
        .risk-data { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 24px; }
        .risk-data div, .risk-field { padding: 9px 10px; border: 1px solid #c3c4c7; border-radius: 4px; }
        .risk-data strong, label { display: block; margin-bottom: 3px; font-size: 13px; }
        .risk-section { margin: 19px 0; }
        .risk-section h2 { margin: 0 0 5px; font-size: 14px; font-weight: 700; }
        .risk-section p { margin: 4px 0; font-size: 14px; }
        .risk-statement { margin: 22px 0; font-size: 14px; }
        .risk-form { margin-top: 28px; padding: 20px; border: 1px solid #9ec5fe; border-radius: 6px; background: #f6faff; }
        .risk-form h2 { margin: 0 0 15px; font-size: 18px; }
        .risk-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .risk-field { background: #fff; }
        .risk-field input, .risk-field select { width: 100%; min-height: 38px; border: 1px solid #8c8f94; border-radius: 3px; padding: 7px 9px; font: inherit; }
        .risk-field-full { grid-column: 1 / -1; }
        .risk-checkbox { display: flex; gap: 9px; align-items: flex-start; margin: 18px 0; font-size: 14px; }
        .risk-checkbox input { margin-top: 3px; }
        .risk-submit { border: 0; border-radius: 4px; padding: 11px 18px; background: #2271b1; color: #fff; cursor: pointer; font-size: 15px; font-weight: 700; }
        .risk-submit:hover { background: #135e96; }
        .risk-notice { margin: 0 0 20px; padding: 12px 14px; border-left: 4px solid #00a32a; background: #edfaef; }
        .risk-error { margin: 0 0 20px; padding: 12px 14px; border-left: 4px solid #d63638; background: #fcf0f1; }
        .risk-accepted { margin-top: 28px; padding: 18px; border: 1px solid #00a32a; border-radius: 6px; background: #edfaef; color: #145a23; }
        .risk-hash { margin-top: 18px; color: #50575e; font-family: monospace; font-size: 11px; overflow-wrap: anywhere; }
        @media (max-width: 600px) { .risk-page { width: 100%; margin: 0; box-shadow: none; } .risk-data, .risk-form-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<main class="risk-page">
    <p class="risk-club"><?php echo esc_html($document['club']); ?></p>
    <h1>IZJAVA O RIZICIMA I PRIHVATANJU ODGOVORNOSTI</h1>

    <?php if ($notice) : ?><div class="risk-notice"><?php echo esc_html($notice); ?></div><?php endif; ?>
    <?php if ($error) : ?><div class="risk-error"><?php echo esc_html($error); ?></div><?php endif; ?>

    <div class="risk-data">
        <div><strong>Naziv akcije i datum održavanja</strong><?php echo esc_html($document['action_name']); ?><br><?php echo esc_html($document['action_date']); ?></div>
        <div><strong>Ime vodiča</strong><?php echo esc_html($document['guide_names']); ?></div>
        <div><strong>Ime i prezime učesnika</strong><?php echo esc_html($document['participant_name']); ?></div>
        <div><strong>Mejl učesnika</strong><?php echo esc_html($registration->email); ?></div>
    </div>

    <?php foreach ($sections as $section) : ?>
        <section class="risk-section">
            <h2><?php echo esc_html($section['title']); ?></h2>
            <?php foreach ($section['items'] as $item) : ?><p>- <?php echo esc_html($item); ?></p><?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <p id="risk-statement-text" class="risk-statement"><?php echo !empty($document['is_minor']) ? 'Izjava o prihvatanju: Kao roditelj / zakonski zastupnik maloletnog učesnika potvrđujem da sam iscrpno pročitao/la i razumeo/la ovu izjavu, te prihvatam sve u njoj navedene uslove i rizike u ime maloletnog učesnika.' : 'Izjava o prihvatanju: Potvrđujem da sam punoletan/na i pravno ovlašćen/a za potpisivanje ove izjave, da sam je iscrpno pročitao/la, razumeo/la i da u svoje ime i u ime svojih naslednika prihvatam sve u njoj navedene uslove.'; ?></p>

    <?php if (!empty($registration->risk_statement_accepted_at)) : ?>
        <div class="risk-accepted">
            <strong>Izjava je prihvaćena i zaključana.</strong><br>
            <?php echo !empty($document['is_minor']) ? 'Potvrdio/la roditelj/staratelj:' : 'Potvrdio/la:'; ?> <?php echo esc_html($registration->risk_signer_name); ?><br>
            Datum i vreme: <?php echo esc_html(wp_date('d.m.Y. H:i', strtotime($registration->risk_statement_accepted_at))); ?>
            <div class="risk-hash">Verifikacioni hash dokumenta: <?php echo esc_html($registration->risk_document_hash); ?></div>
            <p>Podaci se više ne mogu menjati. Ako je potrebna ispravka, kontaktirajte vodiča.</p>
        </div>
    <?php else : ?>
        <form method="post" class="risk-form">
            <?php wp_nonce_field('linktema_accept_risk_statement_' . $token); ?>
            <h2><?php echo !empty($document['is_minor']) ? 'Potvrda roditelja / zakonskog zastupnika' : 'Potvrda učesnika'; ?></h2>
            <div class="risk-form-grid">
                <div class="risk-field">
                    <label for="risk-identifier-type">Identifikacioni dokument</label>
                    <select id="risk-identifier-type" name="risk_statement[identifier_type]" required>
                        <option value="pss_card" <?php selected($form_values['identifier_type'], 'pss_card'); ?>>PSS kartica</option>
                        <option value="id_card" <?php selected($form_values['identifier_type'], 'id_card'); ?>>Broj lične karte</option>
                    </select>
                </div>
                <div class="risk-field">
                    <label for="risk-identifier-value">Broj</label>
                    <input id="risk-identifier-value" name="risk_statement[identifier_value]" value="<?php echo esc_attr($form_values['identifier_value']); ?>" required>
                </div>
                <div class="risk-field">
                    <label for="risk-ice-contact">ICE kontakt</label>
                    <input id="risk-ice-contact" name="risk_statement[ice_contact]" value="<?php echo esc_attr($form_values['ice_contact']); ?>" placeholder="Ime i telefon" required>
                </div>
                <div class="risk-field">
                    <label for="risk-signer-name"><?php echo !empty($document['is_minor']) ? 'Ime i prezime roditelja / zakonskog zastupnika' : 'Ime i prezime potvrđivača'; ?></label>
                    <input id="risk-signer-name" name="risk_statement[signer_name]" value="<?php echo esc_attr($form_values['signer_name']); ?>" required>
                </div>
            </div>
            <p class="risk-retention-notice">Podaci uneti u ovu izjavu — broj planinarske kartice/LK, ICE kontakt i potpis — brišu se iz sistema 10 dana nakon završetka akcije.</p>
            <label class="risk-checkbox"><input type="checkbox" name="risk_statement[accepted]" value="1" required> <span><?php echo !empty($document['is_minor']) ? 'Kao roditelj / zakonski zastupnik pročitao/la sam izjavu i prihvatam navedene uslove i rizike.' : 'Pročitao/la sam izjavu i prihvatam navedene uslove i rizike.'; ?></span></label>
            <button class="risk-submit" type="submit">Prihvatam izjavu</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
