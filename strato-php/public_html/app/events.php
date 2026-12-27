<?php
declare(strict_types=1);

/** The event form: one set of rules for submitting, adding and editing an event. */

/** Reads the posted form. Returns [values for the form, columns to store, error or null]. */
function happy_event_input(PDO $pdo, array $post): array
{
    $input = [];
    foreach (['title', 'titleEn', 'category', 'district', 'venueName', 'startsDate', 'startsTime', 'endsTime', 'recurrenceNote', 'recurrenceNoteEn', 'description', 'descriptionEn', 'officialDomain'] as $name) {
        $raw = $post[$name] ?? '';
        $input[$name] = trim(str_replace("\r\n", "\n", is_string($raw) ? $raw : ''));
    }
    $input['category'] = strtolower($input['category']);
    $input['isRecurring'] = isset($post['isRecurring']);
    $input['timesVary'] = $input['isRecurring'] && isset($post['timesVary']);
    $domain = preg_replace('#^https?://#i', '', strtolower($input['officialDomain'])) ?? '';
    $input['officialDomain'] = rtrim(explode('/', $domain)[0], '.');

    $length = static fn(string $name): int => mb_strlen($input[$name], 'UTF-8');
    $start = happy_event_datetime($input['startsDate'], $input['startsTime']);
    $end = $input['endsTime'] === '' ? null : happy_event_datetime($input['startsDate'], $input['endsTime']);
    $error = match (true) {
        $length('title') < 3 || $length('title') > 180 => 'Geef een geldige titel op (3 tot 180 tekens).',
        $length('titleEn') > 180 => 'De Engelse titel mag maximaal 180 tekens zijn.',
        !array_key_exists($input['category'], happy_valid_categories()) => 'Kies een geldige categorie.',
        !in_array($input['district'], happy_valid_districts(), true) => 'Kies een geldig stadsdeel.',
        $length('venueName') < 2 || $length('venueName') > 160 => 'Vul de locatie of het adres in Almere in.',
        $start === null => 'Vul een geldige datum (YYYY-MM-DD) en tijd (HH:MM) in.',
        $input['endsTime'] !== '' && $end === null => 'Vul een geldige eindtijd (HH:MM) in, of laat hem leeg.',
        $length('recurrenceNote') > 140 || $length('recurrenceNoteEn') > 140 => 'De herhalingsnotitie mag maximaal 140 tekens zijn.',
        happy_text_has_clock_time($input['recurrenceNote'] . ' ' . $input['recurrenceNoteEn']) => 'Zet de tijden in de velden Starttijd en Eindtijd, niet in de herhalingsnotitie. De agenda toont ze er vanzelf bij. Verschillen de tijden per dag? Leg dat dan uit in de beschrijving.',
        $length('description') < 20 || $length('description') > 800 => 'Geef een beschrijving op van 20 tot 800 tekens.',
        $length('descriptionEn') > 800 => 'De Engelse beschrijving mag maximaal 800 tekens zijn.',
        $input['officialDomain'] !== '' && !happy_is_valid_public_domain($input['officialDomain']) => 'Vul alleen een geldige domeinnaam in (bijv. almere.nl).',
        default => null,
    };
    if ($error !== null) {
        return [$input, [], $error];
    }
    if ($end !== null && $end <= $start) {
        $end = $end->modify('+1 day'); // 22:00 to 02:00 ends the next day
    }
    $orNull = static fn(string $name): ?string => $input[$name] !== '' ? $input[$name] : null;
    return [$input, [
        'title' => $input['title'],
        'title_en' => $orNull('titleEn'),
        'description' => $input['description'],
        'description_en' => $orNull('descriptionEn'),
        'category' => $input['category'],
        'district' => $input['district'],
        'venue_name' => $input['venueName'],
        'official_domain' => $orNull('officialDomain'),
        'starts_at' => $start->format('Y-m-d H:i:s'),
        'ends_at' => $end?->format('Y-m-d H:i:s'),
        'is_recurring_weekly' => $input['isRecurring'] ? 1 : 0,
        'recurrence_note_nl' => $orNull('recurrenceNote'),
        'recurrence_note_en' => $orNull('recurrenceNoteEn'),
    ] + (happy_schema_has($pdo, '19_event_times_and_details') ? ['times_vary' => $input['timesVary'] ? 1 : 0] : []), null];
}

/** Null for anything that is not a real date and time, such as 30 February. */
function happy_event_datetime(string $date, string $time): ?DateTimeImmutable
{
    $value = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $time);
    return $value !== false && $value->format('Y-m-d H:i') === $date . ' ' . $time ? $value : null;
}

/** True for "10:00", "10.30" and "9 uur"; dates such as 5.12.2026 do not count. */
function happy_text_has_clock_time(string $text): bool
{
    return preg_match('/(?<![\d.:])([01]?\d|2[0-4])([:.][0-5]\d(?![\d.]*\d)|\s?(uur|am|pm)\b)/i', $text) === 1;
}

/**
 * When the event takes place, for visitors. A recurring event shows its note plus the stored times,
 * so an edited time is always visible. The note alone is shown when the times vary, or when an older
 * note already contains a time (the form no longer accepts that).
 */
function happy_format_event_schedule(array $ev): string
{
    $start = substr((string) ($ev['starts_at'] ?? ''), 0, 16);
    $end = !empty($ev['ends_at']) ? ' – ' . substr((string) $ev['ends_at'], 11, 5) : '';
    if (empty($ev['is_recurring_weekly'])) {
        return $start . $end;
    }
    $note = happy_is_en()
        ? (string) ($ev['recurrence_note_en'] ?: $ev['recurrence_note_nl'] ?: 'Weekly / recurring')
        : (string) ($ev['recurrence_note_nl'] ?: 'Wekelijks / terugkerend');
    // Without SQL 19 there is no times_vary column: then keep the note alone.
    return (int) ($ev['times_vary'] ?? 1) === 1 || happy_text_has_clock_time($note)
        ? $note
        : $note . ' · ' . substr($start, 11) . $end;
}

/** Start for search engines: local time with its offset, or only the date when the times vary. */
function happy_event_start_iso(array $ev): string
{
    $start = new DateTimeImmutable((string) $ev['starts_at'], new DateTimeZone('Europe/Amsterdam'));
    return $start->format(!empty($ev['is_recurring_weekly']) && !empty($ev['times_vary']) ? 'Y-m-d' : DATE_ATOM);
}

/** Extra columns for the event lists, once SQL 19 has been applied. */
function happy_event_extra_columns(PDO $pdo): string
{
    return happy_schema_has($pdo, '19_event_times_and_details') ? ', times_vary, moderator_note' : '';
}

/** A local_events row in the shape of the form. */
function happy_event_form_values(array $ev): array
{
    return [
        'title' => (string) $ev['title'],
        'titleEn' => (string) $ev['title_en'],
        'category' => (string) $ev['category'],
        'district' => (string) $ev['district'],
        'venueName' => (string) $ev['venue_name'],
        'startsDate' => substr((string) $ev['starts_at'], 0, 10),
        'startsTime' => substr((string) $ev['starts_at'], 11, 5),
        'endsTime' => substr((string) $ev['ends_at'], 11, 5),
        'isRecurring' => (int) $ev['is_recurring_weekly'] === 1,
        'timesVary' => (int) ($ev['times_vary'] ?? 0) === 1,
        'recurrenceNote' => (string) $ev['recurrence_note_nl'],
        'recurrenceNoteEn' => (string) $ev['recurrence_note_en'],
        'description' => (string) $ev['description'],
        'descriptionEn' => (string) $ev['description_en'],
        'officialDomain' => (string) $ev['official_domain'],
    ];
}

/** True when a one-time event has dropped out of the public calendar (same rule as repo_list_active_events). */
function happy_event_is_past(array $ev): bool
{
    return empty($ev['is_recurring_weekly']) && ($ev['ends_at'] ?? $ev['starts_at']) < gmdate('Y-m-d H:i:s');
}

function repo_find_event(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM local_events WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Saves the columns of happy_event_input(). Status and web address stay the same. */
function repo_admin_update_event(PDO $pdo, int $adminUserId, int $id, array $columns): void
{
    $set = implode(', ', array_map(static fn(string $c): string => $c . ' = ?', array_keys($columns)));
    $stmt = $pdo->prepare('UPDATE local_events SET ' . $set . ' WHERE id = ?');
    $stmt->execute([...array_values($columns), $id]);
    if ($stmt->rowCount() > 0) {
        repo_record_audit($pdo, $adminUserId, 'event.updated', 'Agenda-item #' . $id . ' bewerkt: ' . $columns['title']);
    }
}

function repo_user_events(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT slug, title, title_en, district, category, venue_name, starts_at, ends_at, is_recurring_weekly, '
        . 'recurrence_note_nl, recurrence_note_en, status' . happy_event_extra_columns($pdo) . ' FROM local_events WHERE submitted_by_user_id = ? ORDER BY id DESC LIMIT 50'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function view_portal_events(array $events): string
{
    ob_start();
    ?>
    <section class="section">
        <div class="section-head">
            <h2><?= e(t('portal_events_h2')) ?></h2>
            <span class="tag"><?= count($events) ?></span>
        </div>
        <?php if ($events === []): ?>
            <p class="muted"><?= e(t('portal_events_empty')) ?></p>
        <?php else: ?>
            <div class="portal-list">
                <?php foreach ($events as $ev): ?>
                    <?php $past = happy_event_is_past($ev); ?>
                    <article class="info-card portal-item">
                        <div class="card-meta">
                            <span class="eyebrow page-eyebrow"><?= e($ev['district']) ?> · <?= e(happy_category_display_name($ev['category'])) ?></span>
                            <span class="status-pill status-<?= e($ev['status'] === 'hidden' ? 'withdrawn' : $ev['status']) ?>"><?= e(happy_status_label($ev['status'])) ?></span>
                        </div>
                        <h3><?= e(happy_is_en() && !empty($ev['title_en']) ? $ev['title_en'] : $ev['title']) ?></h3>
                        <p class="muted"><?= e(happy_format_event_schedule($ev)) ?> · <?= e($ev['venue_name']) ?><?= $past ? ' · ' . e(t('events_past')) : '' ?></p>
                        <?php if ($ev['status'] === 'rejected' && !empty($ev['moderator_note'])): ?>
                            <p class="mod-note"><?= e(t('portal_events_reason')) ?> <?= e((string) $ev['moderator_note']) ?></p>
                        <?php endif; ?>
                        <?php if ($ev['status'] === 'approved' && !$past): ?>
                            <div class="page-actions">
                                <a class="reset-link" href="<?= e(happy_route_path('event_detail', null, (string) $ev['slug'])) ?>"><?= e(t('portal_events_view')) ?></a>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}
