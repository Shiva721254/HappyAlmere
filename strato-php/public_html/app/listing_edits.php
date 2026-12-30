<?php
declare(strict_types=1);

/**
 * Verified owners propose changes to their own listing; an administrator compares old and new and
 * approves with one click. Category, district, partner status and visibility stay with the editors.
 */

/** Editable fields: form name => label and type. */
function happy_listing_edit_fields(): array
{
    return [
        'title' => ['Naam van de plek', 'text'],
        'description' => ['Nederlandse beschrijving', 'text'],
        'titleEn' => ['Engelse naam', 'text'],
        'descriptionEn' => ['Engelse beschrijving', 'text'],
        'officialDomain' => ['Officiële website', 'text'],
        'streetAddress' => ['Straat en huisnummer', 'text'],
        'postalCode' => ['Postcode', 'text'],
        'openingHoursNote' => ['Openingstijden (Nederlands)', 'text'],
        'openingHoursNoteEn' => ['Openingstijden (Engels)', 'text'],
        'isFreeEntry' => ['Gratis toegang', 'bool'],
        'isFamilyFriendly' => ['Kindvriendelijk', 'bool'],
        'isWheelchairAccessible' => ['Rolstoeltoegankelijk', 'bool'],
    ];
}

/** Current values of a discovery_entries row, in the shape of the edit form. */
function happy_listing_form_values(array $entry): array
{
    $src = happy_extract_source($entry['description'] ?? '');
    $srcEn = happy_extract_source($entry['description_en'] ?? '');
    return [
        'title' => (string) $entry['title'],
        'description' => $src['clean'],
        'titleEn' => (string) ($entry['title_en'] ?? ''),
        'descriptionEn' => $srcEn['clean'],
        'officialDomain' => (string) ($src['domain'] ?? ($srcEn['domain'] ?? '')),
        'streetAddress' => (string) ($entry['street_address'] ?? ''),
        'postalCode' => (string) ($entry['postal_code'] ?? ''),
        'openingHoursNote' => (string) ($entry['opening_hours_note'] ?? ''),
        'openingHoursNoteEn' => (string) ($entry['opening_hours_note_en'] ?? ''),
        'isFreeEntry' => (int) ($entry['is_free_entry'] ?? 0) === 1,
        'isFamilyFriendly' => (int) ($entry['is_family_friendly'] ?? 0) === 1,
        'isWheelchairAccessible' => (int) ($entry['is_wheelchair_accessible'] ?? 0) === 1,
    ];
}

/** Reads the posted form into the same shape, with line endings and the domain normalised. */
function happy_listing_posted_values(array $post): array
{
    $values = [];
    foreach (happy_listing_edit_fields() as $name => [, $type]) {
        $raw = $post[$name] ?? '';
        $values[$name] = $type === 'bool'
            ? isset($post[$name])
            : trim(str_replace("\r\n", "\n", is_string($raw) ? $raw : ''));
    }
    $domain = preg_replace('#^https?://#i', '', strtolower($values['officialDomain'])) ?? '';
    $values['officialDomain'] = rtrim(explode('/', $domain)[0], '.');
    $values['postalCode'] = strtoupper($values['postalCode']);
    return $values;
}

/** Shared by the first submission and the owner's editor. */
function happy_location_error(string $streetAddress, string $postalCode, string $openingHoursNote): ?string
{
    return match (true) {
        mb_strlen($streetAddress, 'UTF-8') > 160 => 'Het adres mag maximaal 160 tekens zijn.',
        $postalCode !== '' && !preg_match('/^[1-9]\d{3} ?[A-Z]{2}$/', $postalCode) => 'Vul een geldige postcode in, bijvoorbeeld 1315 TA.',
        mb_strlen($openingHoursNote, 'UTF-8') > 220 => 'De openingstijden mogen maximaal 220 tekens zijn.',
        default => null,
    };
}

function happy_listing_values_error(array $v): ?string
{
    $length = static fn(string $s): int => mb_strlen($s, 'UTF-8');
    return match (true) {
        $length($v['title']) < 3 || $length($v['title']) > 180 => 'Geef een naam op van 3 tot 180 tekens.',
        $length($v['description']) < 20 || $length($v['description']) > 800 => 'Geef een beschrijving op van 20 tot 800 tekens.',
        $length($v['titleEn']) > 180 => 'De Engelse naam mag maximaal 180 tekens zijn.',
        $length($v['descriptionEn']) > 800 => 'De Engelse beschrijving mag maximaal 800 tekens zijn.',
        $v['officialDomain'] !== '' && !happy_is_valid_public_domain($v['officialDomain']) => 'Vul alleen een geldige domeinnaam in, bijvoorbeeld almere.nl.',
        $length($v['openingHoursNoteEn']) > 220 => 'De openingstijden mogen maximaal 220 tekens zijn.',
        default => happy_location_error($v['streetAddress'], $v['postalCode'], $v['openingHoursNote']),
    };
}

/** Text of a value for the comparison table. */
function happy_listing_value_text(mixed $value): string
{
    if (is_bool($value)) {
        return $value ? 'Ja' : 'Nee';
    }
    return $value === '' || $value === null ? '(leeg)' : (string) $value;
}

/** The listing when this user is its verified owner, else null. */
function repo_owned_entry(PDO $pdo, int $userId, string $slug): ?array
{
    $stmt = $pdo->prepare('SELECT id FROM discovery_entries WHERE slug = ? AND owner_user_id = ? AND owner_verified_at IS NOT NULL');
    $stmt->execute([$slug, $userId]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : repo_admin_find_entry($pdo, (int) $id);
}

function repo_pending_edit_for_owner(PDO $pdo, int $userId, string $slug): ?array
{
    $stmt = $pdo->prepare("SELECT id, changes FROM listing_edits WHERE user_id = ? AND entry_slug = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId, $slug]);
    $row = $stmt->fetch();
    return $row ? ['id' => (int) $row['id'], 'changes' => json_decode((string) $row['changes'], true, 8, JSON_THROW_ON_ERROR)] : null;
}

function repo_create_listing_edit(PDO $pdo, int $userId, string $slug, array $changes): void
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE listing_edits SET status = 'withdrawn', reviewed_at = UTC_TIMESTAMP() WHERE user_id = ? AND entry_slug = ? AND status = 'pending'")
            ->execute([$userId, $slug]);
        $pdo->prepare('INSERT INTO listing_edits (user_id, entry_slug, changes) VALUES (?, ?, ?)')
            ->execute([$userId, $slug, json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        repo_record_audit($pdo, $userId, 'edit.created', 'Wijziging voorgesteld voor ' . $slug);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function repo_withdraw_listing_edit(PDO $pdo, int $id, int $userId): bool
{
    $stmt = $pdo->prepare("UPDATE listing_edits SET status = 'withdrawn', reviewed_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ? AND status = 'pending'");
    $stmt->execute([$id, $userId]);
    return $stmt->rowCount() > 0;
}

/** Recent proposals of one user, or (userId null) every pending proposal for the editors. */
function repo_listing_edits(PDO $pdo, ?int $userId): array
{
    if (!happy_schema_has($pdo, '17_listing_edits')) {
        return [];
    }
    $sql = 'SELECT l.id, l.entry_slug, l.changes, l.status, l.moderator_note, l.created_at, l.user_id, '
        . 'd.id AS entry_id, d.title AS entry_title, (d.owner_user_id = l.user_id) AS still_owner '
        . 'FROM listing_edits l LEFT JOIN discovery_entries d ON d.slug = l.entry_slug ';
    if ($userId === null) {
        $stmt = $pdo->query($sql . "WHERE l.status = 'pending' ORDER BY l.id ASC LIMIT 100");
    } else {
        $stmt = $pdo->prepare($sql . 'WHERE l.user_id = ? ORDER BY l.id DESC LIMIT 20');
        $stmt->execute([$userId]);
    }
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['changes'] = json_decode((string) $row['changes'], true, 8, JSON_THROW_ON_ERROR);
        // The editors compare with what is live now, not with what it was when the owner sent it.
        $entry = $userId === null && $row['entry_id'] !== null ? repo_admin_find_entry($pdo, (int) $row['entry_id']) : null;
        $row['current'] = $entry === null ? null : happy_listing_form_values($entry);
    }
    return $rows;
}

/**
 * Approves or rejects a pending proposal. Approval applies only the changed fields, and only while
 * the proposer still owns the listing.
 */
function repo_decide_listing_edit(PDO $pdo, int $id, int $adminUserId, bool $approve, string $note): bool
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT user_id, entry_slug, changes FROM listing_edits WHERE id = ? AND status = 'pending' FOR UPDATE");
        $stmt->execute([$id]);
        $edit = $stmt->fetch();
        $entry = $edit ? repo_owned_entry($pdo, (int) $edit['user_id'], (string) $edit['entry_slug']) : null;
        if (!$edit || ($approve && $entry === null)) {
            $pdo->rollBack();
            return false;
        }
        if ($approve) {
            $changes = json_decode((string) $edit['changes'], true, 8, JSON_THROW_ON_ERROR);
            $v = array_merge(happy_listing_form_values($entry), array_intersect_key($changes, happy_listing_edit_fields()));
            repo_admin_update_entry(
                $pdo,
                $adminUserId,
                (int) $entry['id'],
                $v['title'],
                (string) $entry['category'],
                (string) $entry['district'],
                $v['description'],
                $v['officialDomain'],
                (int) $entry['is_published'] === 1,
                $v['titleEn'],
                $v['descriptionEn'],
                $v + [
                    'partnerTier' => $entry['partner_tier'],
                    'partnerUntil' => $entry['partner_until'],
                    'partnerTagline' => $entry['partner_tagline'],
                    'partnerTaglineEn' => $entry['partner_tagline_en'],
                    'partnerCtaLabel' => $entry['partner_cta_label'],
                ]
            );
        }
        $pdo->prepare('UPDATE listing_edits SET status = ?, moderator_note = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?')
            ->execute([$approve ? 'approved' : 'rejected', $note !== '' ? $note : null, $id]);
        repo_record_audit($pdo, $adminUserId, $approve ? 'edit.approved' : 'edit.rejected', 'Wijziging #' . $id . ' voor /ontdek/' . $edit['entry_slug'] . ($approve ? ' doorgevoerd.' : ' afgewezen.'));
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function view_listing_edit_form(array $entry, array $v, ?string $error, bool $hasPending): string
{
    $slug = rawurlencode((string) $entry['slug']);
    $text = static function (string $name, string $label, int $max, string $hint = '', string $attrs = '') use ($v): string {
        return '<div class="form-field"><label for="' . $name . '">' . e($label) . '</label>'
            . '<input id="' . $name . '" name="' . $name . '" type="text" maxlength="' . $max . '" value="' . e($v[$name]) . '"' . $attrs
            . ($hint === '' ? '>' : ' aria-describedby="' . $name . '-hint"><span class="field-hint" id="' . $name . '-hint">' . e($hint) . '</span>') . '</div>';
    };
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card portal-form-card">
        <p class="eyebrow page-eyebrow">Ondernemersportaal</p>
        <h1><?= e($entry['title']) ?> bewerken</h1>
        <p class="muted">Pas aan wat niet meer klopt. De redactie controleert je wijziging voordat die op de site verschijnt.</p>
        <?php if ($hasPending): ?><div class="alert-success" role="status">Je vorige wijziging wacht nog op beoordeling en staat hieronder ingevuld. Als je opnieuw opslaat, vervangt dat je vorige wijziging.</div><?php endif; ?>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="/portal/plek/<?= $slug ?>/bewerken" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
            <?= $text('title', 'Naam van de plek', 180, '', ' required minlength="3"') ?>
            <div class="form-field">
                <label for="description">Beschrijving in het Nederlands</label>
                <textarea id="description" name="description" required minlength="20" maxlength="800" aria-describedby="description-hint"><?= e($v['description']) ?></textarea>
                <span class="field-hint" id="description-hint">Feitelijk en zonder namen of telefoonnummers van personen.</span>
            </div>
            <?= $text('openingHoursNote', 'Openingstijden', 220, 'Bijvoorbeeld: di t/m zo 10:00-17:00, maandag gesloten') ?>
            <?= $text('streetAddress', 'Straat en huisnummer', 160) ?>
            <?= $text('postalCode', 'Postcode', 7) ?>
            <?= $text('officialDomain', 'Website (alleen de domeinnaam)', 100, 'Bijvoorbeeld: mijnplekalmere.nl') ?>
            <fieldset class="form-field">
                <legend>Kenmerken</legend>
                <?php foreach (['isFreeEntry', 'isFamilyFriendly', 'isWheelchairAccessible'] as $name): ?>
                    <label><input type="checkbox" name="<?= $name ?>" value="1" <?= $v[$name] ? 'checked' : '' ?>> <?= e(happy_listing_edit_fields()[$name][0]) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <h2>Engels, voor happyalmere.com (optioneel)</h2>
            <?= $text('titleEn', 'Naam in het Engels', 180) ?>
            <div class="form-field">
                <label for="descriptionEn">Beschrijving in het Engels</label>
                <textarea id="descriptionEn" name="descriptionEn" maxlength="800"><?= e($v['descriptionEn']) ?></textarea>
            </div>
            <?= $text('openingHoursNoteEn', 'Openingstijden in het Engels', 220) ?>
            <?= happy_rules_hint(happy_is_en() ? 'By sending this in' : 'Door dit in te dienen') ?>
            <div class="page-actions">
                <button type="submit" class="button">Wijziging indienen</button>
                <a class="reset-link" href="/portal">Annuleren</a>
            </div>
        </form>
        <p class="muted">Klopt de categorie of het stadsdeel niet? <a href="/portal/claim/<?= $slug ?>">Geef dat door aan de redactie</a>.</p>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

/** The owner's own proposals, for the portal page. */
function view_portal_listing_edits(array $edits): string
{
    if ($edits === []) {
        return '';
    }
    $fields = happy_listing_edit_fields();
    ob_start();
    ?>
    <section class="section">
        <div class="section-head"><h2>Mijn wijzigingen</h2><span class="tag"><?= count($edits) ?></span></div>
        <div class="portal-list">
            <?php foreach ($edits as $edit): ?>
                <article class="info-card portal-item">
                    <div class="card-meta">
                        <span class="eyebrow page-eyebrow"><?= e((string) ($edit['entry_title'] ?? $edit['entry_slug'])) ?></span>
                        <span class="status-pill status-<?= e($edit['status']) ?>"><?= e(happy_status_label($edit['status'])) ?></span>
                    </div>
                    <p>Gewijzigd: <?= e(implode(', ', array_map(static fn(string $k): string => $fields[$k][0] ?? $k, array_keys($edit['changes'])))) ?></p>
                    <?php if (!empty($edit['moderator_note'])): ?><p class="mod-note">Redactienotitie: <?= e($edit['moderator_note']) ?></p><?php endif; ?>
                    <?php if ($edit['status'] === 'pending'): ?>
                        <form method="post" action="/portal/wijziging/<?= (int) $edit['id'] ?>/intrekken" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
                            <button type="submit" class="link-button">Wijziging intrekken</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
    return (string) ob_get_clean();
}

/** Pending proposals with the live and the proposed value side by side, for /admin/moderatie. */
function view_moderation_listing_edits(array $edits): string
{
    $fields = happy_listing_edit_fields();
    ob_start();
    ?>
    <section class="section">
        <div class="section-head"><h2>Wijzigingen van eigenaren</h2><span class="tag"><?= count($edits) ?></span></div>
        <?php if ($edits === []): ?><p class="muted">Geen openstaande wijzigingen op dit moment.</p><?php endif; ?>
        <div class="portal-list">
            <?php foreach ($edits as $edit): ?>
                <article class="info-card portal-item">
                    <h3><a href="/ontdek/<?= rawurlencode((string) $edit['entry_slug']) ?>"><?= e((string) ($edit['entry_title'] ?? $edit['entry_slug'])) ?></a></h3>
                    <table class="data-table edit-diff">
                        <caption>Voorgesteld op <?= e((string) $edit['created_at']) ?></caption>
                        <thead><tr><th scope="col">Onderdeel</th><th scope="col">Nu op de site</th><th scope="col">Nieuw</th></tr></thead>
                        <tbody>
                        <?php foreach ($edit['changes'] as $name => $value): ?>
                            <tr>
                                <th scope="row"><?= e($fields[$name][0] ?? (string) $name) ?></th>
                                <td><?= nl2br(e(happy_listing_value_text($edit['current'][$name] ?? ''))) ?></td>
                                <td><?= nl2br(e(happy_listing_value_text($value))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if ((int) ($edit['still_owner'] ?? 0) !== 1): ?><p class="alert-error">De indiener is geen eigenaar meer van deze plek. Goedkeuren kan daarom niet.</p><?php endif; ?>
                    <div class="mod-actions">
                        <?php foreach (['goedkeuren' => ['Goedkeuren &amp; doorvoeren', 'button', 'Notitie bij goedkeuring'], 'afwijzen' => ['Afwijzen', 'button-danger', 'Reden van afwijzing (zichtbaar voor eigenaar)']] as $verb => [$label, $class, $placeholder]): ?>
                            <form method="post" action="/admin/moderatie/wijziging/<?= (int) $edit['id'] ?>/<?= $verb ?>" class="mod-form">
                                <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
                                <input type="text" name="moderatorNote" maxlength="400"<?= $verb === 'afwijzen' ? ' required' : '' ?> aria-label="<?= e($placeholder) ?>" placeholder="<?= e($placeholder) ?>">
                                <button type="submit" class="<?= $class ?>"><?= $label ?></button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
    return (string) ob_get_clean();
}
