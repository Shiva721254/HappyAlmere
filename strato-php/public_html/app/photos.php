<?php
declare(strict_types=1);

/**
 * Photos of a listing. A verified owner sends one in, an administrator approves it.
 *
 * An uploaded file is never stored or shown. It is decoded to plain pixels and drawn again as a new
 * JPEG, so hidden code, GPS position, camera data and anything else in the file stay behind.
 */

const HAPPY_PHOTO_MAX_PER_LISTING = 3;
const HAPPY_PHOTO_MAX_BYTES = 10 * 1024 * 1024;
const HAPPY_PHOTO_MAX_PIXELS = 25_000_000;
const HAPPY_PHOTO_MAX_SIDE = 1200;

function happy_photos_available(PDO $pdo): bool
{
    return happy_photo_formats_supported() && happy_schema_has($pdo, '22_listing_photos');
}

function happy_photo_formats_supported(): bool
{
    return function_exists('imagecreatefromjpeg') && function_exists('imagecreatefrompng') && function_exists('imagecreatefromwebp');
}

function happy_ini_bytes(string $name): int
{
    $value = trim((string) ini_get($name));
    $unit = ['k' => 1024, 'm' => 1024 ** 2, 'g' => 1024 ** 3][strtolower(substr($value, -1))] ?? 1;
    return (int) $value * $unit;
}

/** The largest photo this server accepts: our own limit, or a lower one from the PHP settings. */
function happy_photo_max_bytes(): int
{
    // post_max_size covers the whole form, so leave room for the other fields.
    $limits = array_filter([happy_ini_bytes('upload_max_filesize'), happy_ini_bytes('post_max_size') - 65536], static fn(int $n): bool => $n > 0);
    return min(HAPPY_PHOTO_MAX_BYTES, ...$limits);
}

function happy_photo_max_label(): string
{
    return floor(happy_photo_max_bytes() / 1024 ** 2) . ' MB';
}

/** Decoding needs about 5 bytes per pixel, so a small file can still ask for a lot of memory. */
function happy_photo_fits_memory(int $pixels): bool
{
    $needed = memory_get_usage(true) + $pixels * 5 + 24 * 1024 ** 2;
    $limit = happy_ini_bytes('memory_limit');
    if ($limit > 0 && $limit < $needed) {
        @ini_set('memory_limit', '256M');
        $limit = happy_ini_bytes('memory_limit');
    }
    return $limit <= 0 || $limit >= $needed;
}

/** EXIF orientation (1 to 8) of a JPEG. Read here because the exif extension is not always installed. */
function happy_jpeg_orientation(string $data): int
{
    $pos = 2;
    while (($data[$pos] ?? '') === "\xFF" && strlen($data) >= $pos + 4) {
        $marker = ord($data[$pos + 1]);
        $length = unpack('n', $data, $pos + 2)[1];
        if ($marker === 0xDA || $length < 2) {
            return 1;
        }
        $tiff = substr($data, $pos + 4, $length - 2);
        $pos += 2 + $length;
        if ($marker !== 0xE1 || !str_starts_with($tiff, "Exif\0\0")) {
            continue;
        }
        $tiff = substr($tiff, 6);
        $little = str_starts_with($tiff, 'II');
        $short = static fn(int $at): int => strlen($tiff) >= $at + 2 ? unpack($little ? 'v' : 'n', $tiff, $at)[1] : 0;
        $ifd = strlen($tiff) >= 8 ? unpack($little ? 'V' : 'N', $tiff, 4)[1] : 0;
        for ($i = 0, $count = $short($ifd); $i < $count; $i++) {
            $entry = $ifd + 2 + 12 * $i;
            if ($entry + 12 > strlen($tiff)) {
                break;
            }
            if ($short($entry) === 0x0112) {
                $value = $short($entry + 8);
                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }
        return 1;
    }
    return 1;
}

/**
 * Turns an uploaded file into a clean JPEG.
 * @return array{image: string, width: int, height: int}|string the picture, or the reason it was refused
 */
function happy_photo_clean(string $file): array|string
{
    $unreadable = 'Dit bestand is geen leesbare foto. Kies een JPG-, PNG- of WebP-bestand.';
    // The content decides what the file is; its name and the type sent by the browser are ignored.
    $info = @getimagesize($file);
    if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        return $unreadable;
    }
    [$width, $height, $type] = $info;
    if (max($width, $height) < 600 || min($width, $height) < 300) {
        return 'Deze foto is te klein. De lange kant moet minstens 600 pixels zijn en de korte kant 300.';
    }
    // Checked before decoding: a tiny file can claim to be a gigantic picture.
    if ($width * $height > HAPPY_PHOTO_MAX_PIXELS || !happy_photo_fits_memory($width * $height)) {
        return 'Deze foto heeft te veel pixels. Verklein hem tot ongeveer 4000 pixels breed en probeer het opnieuw.';
    }

    $source = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
        IMAGETYPE_PNG => @imagecreatefrompng($file),
        IMAGETYPE_WEBP => @imagecreatefromwebp($file),
    };
    if ($source === false) {
        return $unreadable;
    }

    $scale = min(1, HAPPY_PHOTO_MAX_SIDE / max($width, $height));
    $newWidth = max(1, (int) round($width * $scale));
    $newHeight = max(1, (int) round($height * $scale));
    $photo = imagecreatetruecolor($newWidth, $newHeight);
    imagefill($photo, 0, 0, imagecolorallocate($photo, 255, 255, 255)); // JPEG has no transparency
    imagecopyresampled($photo, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
    unset($source);

    // Phones store a portrait photo sideways plus a note in EXIF; that note is dropped, so turn it here.
    $orientation = $type === IMAGETYPE_JPEG ? happy_jpeg_orientation((string) file_get_contents($file)) : 1;
    $angle = [3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$orientation] ?? 0;
    if ($angle !== 0) {
        $photo = imagerotate($photo, $angle, 0);
    }
    if (in_array($orientation, [2, 4, 5, 7], true)) {
        imageflip($photo, IMG_FLIP_HORIZONTAL);
    }

    ob_start();
    imagejpeg($photo, null, 82);
    return ['image' => (string) ob_get_clean(), 'width' => imagesx($photo), 'height' => imagesy($photo)];
}

/** Checks one entry of $_FILES and cleans it. Same return value as happy_photo_clean(). */
function happy_photo_from_upload(mixed $upload): array|string
{
    $error = is_array($upload) && is_int($upload['error'] ?? null) ? $upload['error'] : UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return 'Kies eerst een foto.';
    }
    if ($error === UPLOAD_ERR_INI_SIZE || ($error === UPLOAD_ERR_OK && $upload['size'] > HAPPY_PHOTO_MAX_BYTES)) {
        return 'Deze foto is te groot. De grens is ' . happy_photo_max_label() . '.';
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
        return 'De foto is niet goed aangekomen. Probeer het opnieuw.';
    }
    return happy_photo_clean($upload['tmp_name']);
}

/** Saves a photo for approval. False when the user no longer owns the listing or it already has the maximum. */
function repo_add_photo(PDO $pdo, int $userId, string $slug, string $altText, array $photo): bool
{
    $pdo->beginTransaction();
    try {
        // Locks the listing, so two uploads at the same moment cannot both take the last place.
        $stmt = $pdo->prepare('SELECT id FROM discovery_entries WHERE slug = ? AND owner_user_id = ? AND owner_verified_at IS NOT NULL FOR UPDATE');
        $stmt->execute([$slug, $userId]);
        if ($stmt->fetchColumn() === false || repo_photo_count($pdo, $userId, $slug) >= HAPPY_PHOTO_MAX_PER_LISTING) {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('INSERT INTO listing_photos (user_id, entry_slug, alt_text, image, width, height) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $slug, $altText, $photo['image'], $photo['width'], $photo['height']]);
        repo_record_audit($pdo, $userId, 'photo.created', 'Foto #' . $pdo->lastInsertId() . ' ingediend voor ' . $slug);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Declined photos do not count: they no longer hold a picture. */
function repo_photo_count(PDO $pdo, int $userId, string $slug): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM listing_photos WHERE user_id = ? AND entry_slug = ? AND status <> 'rejected'");
    $stmt->execute([$userId, $slug]);
    return (int) $stmt->fetchColumn();
}

function repo_owner_photos(PDO $pdo, int $userId, string $slug): array
{
    $stmt = $pdo->prepare('SELECT id, alt_text, width, height, status, moderator_note FROM listing_photos WHERE user_id = ? AND entry_slug = ? ORDER BY id');
    $stmt->execute([$userId, $slug]);
    return $stmt->fetchAll();
}

/** Only photos sent in by the current owner are public: when a listing changes hands, the old ones disappear. */
function repo_public_photos(PDO $pdo, string $slug): array
{
    if (!happy_schema_has($pdo, '22_listing_photos')) {
        return [];
    }
    $stmt = $pdo->prepare(
        'SELECT p.id, p.alt_text, p.width, p.height FROM listing_photos p JOIN discovery_entries d ON d.slug = p.entry_slug '
        . "WHERE p.entry_slug = ? AND p.status = 'approved' AND d.owner_user_id = p.user_id AND d.owner_verified_at IS NOT NULL ORDER BY p.id"
    );
    $stmt->execute([$slug]);
    return $stmt->fetchAll();
}

/** Photos for the editors: waiting ones first, then those on the site. */
function repo_moderation_photos(PDO $pdo): array
{
    if (!happy_schema_has($pdo, '22_listing_photos')) {
        return [];
    }
    return $pdo->query(
        'SELECT p.id, p.entry_slug, p.alt_text, p.width, p.height, p.status, p.created_at, d.title AS entry_title, '
        . '(d.owner_user_id = p.user_id AND d.owner_verified_at IS NOT NULL) AS still_owner '
        . 'FROM listing_photos p LEFT JOIN discovery_entries d ON d.slug = p.entry_slug '
        . "WHERE p.status <> 'rejected' ORDER BY p.status = 'pending' DESC, p.id LIMIT 200"
    )->fetchAll();
}

/** One photo with its picture, and whether everybody may see it. */
function repo_find_photo(PDO $pdo, int $id): ?array
{
    if (!happy_schema_has($pdo, '22_listing_photos')) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT p.user_id, p.image, (p.status = 'approved' AND d.is_published = 1 AND d.owner_user_id = p.user_id AND d.owner_verified_at IS NOT NULL) AS is_public "
        . 'FROM listing_photos p LEFT JOIN discovery_entries d ON d.slug = p.entry_slug WHERE p.id = ? AND p.image IS NOT NULL'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function repo_delete_photo(PDO $pdo, int $userId, int $id): bool
{
    $stmt = $pdo->prepare('DELETE FROM listing_photos WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
    if ($stmt->rowCount() === 0) {
        return false;
    }
    repo_record_audit($pdo, $userId, 'photo.deleted', 'Foto #' . $id . ' verwijderd door de eigenaar.');
    return true;
}

/** Approves a waiting photo, or declines one. Declining also takes a photo off the site and erases the picture. */
function repo_decide_photo(PDO $pdo, int $id, int $adminUserId, bool $approve, string $note): bool
{
    $stmt = $pdo->prepare($approve
        ? "UPDATE listing_photos p JOIN discovery_entries d ON d.slug = p.entry_slug AND d.owner_user_id = p.user_id AND d.owner_verified_at IS NOT NULL
            SET p.status = 'approved', p.moderator_note = ?, p.reviewed_at = UTC_TIMESTAMP() WHERE p.id = ? AND p.status = 'pending'"
        : "UPDATE listing_photos SET status = 'rejected', image = NULL, moderator_note = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ? AND status <> 'rejected'");
    $stmt->execute([$note !== '' ? $note : null, $id]);
    if ($stmt->rowCount() === 0) {
        return false;
    }
    repo_record_audit($pdo, $adminUserId, $approve ? 'photo.approved' : 'photo.rejected', 'Foto #' . $id . ($approve ? ' goedgekeurd.' : ' afgewezen en gewist.'));
    return true;
}

function view_photo_img(array $photo, string $extra = ''): string
{
    // The owner writes the description in Dutch; screen readers on the English site need to know that.
    return '<img src="/foto/' . (int) $photo['id'] . '" alt="' . e($photo['alt_text']) . '" width="' . (int) $photo['width'] . '" height="' . (int) $photo['height'] . '" loading="lazy"'
        . (happy_is_en() ? ' lang="nl"' : '') . $extra . '>';
}

function view_detail_photos(array $photos): string
{
    if ($photos === []) {
        return '';
    }
    return '<div class="photo-grid">' . implode('', array_map(static fn(array $p): string => view_photo_img($p, ' itemprop="image"'), $photos)) . '</div>';
}

function view_portal_photos(array $entry, array $photos, string $altText, ?string $status, ?string $error): string
{
    $slug = rawurlencode((string) $entry['slug']);
    $used = count(array_filter($photos, static fn(array $p): bool => $p['status'] !== 'rejected'));
    ob_start();
    ?>
<section class="wrap section">
    <div class="auth-card portal-form-card">
        <p class="eyebrow page-eyebrow">Ondernemersportaal</p>
        <h1>Foto's van <?= e($entry['title']) ?></h1>
        <p class="muted">Je kunt <?= HAPPY_PHOTO_MAX_PER_LISTING ?> foto's plaatsen. De redactie bekijkt elke foto voordat bezoekers hem zien.</p>
        <?php if ($status): ?><div class="alert-success" role="status"><?= e($status) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php foreach ($photos as $i => $photo): ?>
            <article class="photo-item">
                <?php if ($photo['status'] !== 'rejected'): ?><?= view_photo_img($photo) ?><?php endif; ?>
                <p><span class="status-pill status-<?= e($photo['status']) ?>"><?= e(happy_status_label($photo['status'])) ?></span> <?= e($photo['alt_text']) ?></p>
                <?php if (!empty($photo['moderator_note'])): ?><p class="mod-note">Redactienotitie: <?= e($photo['moderator_note']) ?></p><?php endif; ?>
                <form method="post" action="/portal/foto/<?= (int) $photo['id'] ?>/verwijderen" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
                    <input type="hidden" name="slug" value="<?= e((string) $entry['slug']) ?>">
                    <button type="submit" class="link-button" aria-label="Foto <?= $i + 1 ?> verwijderen">Verwijderen</button>
                </form>
            </article>
        <?php endforeach; ?>
        <?php if ($used < HAPPY_PHOTO_MAX_PER_LISTING): ?>
            <h2>Foto toevoegen</h2>
            <form method="post" action="/portal/plek/<?= $slug ?>/fotos" enctype="multipart/form-data" class="stack-form">
                <input type="hidden" name="_csrf" value="<?= e(happy_csrf_token()) ?>">
                <div class="form-field">
                    <label for="photo">Foto</label>
                    <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required aria-describedby="photo-hint">
                    <span class="field-hint" id="photo-hint">JPG, PNG of WebP, tot <?= happy_photo_max_label() ?>. Locatie- en cameragegevens worden uit de foto verwijderd.</span>
                </div>
                <div class="form-field">
                    <label for="altText">Wat is er op de foto te zien?</label>
                    <input id="altText" name="altText" type="text" minlength="5" maxlength="160" required value="<?= e($altText) ?>" aria-describedby="alt-hint">
                    <span class="field-hint" id="alt-hint">Voor bezoekers die de foto niet kunnen zien. Bijvoorbeeld: terras aan het water met tien tafels.</span>
                </div>
                <div class="form-field">
                    <label><input type="checkbox" name="consent" value="1" required> <?= e(happy_photo_consent_text()) ?></label>
                </div>
                <?= happy_rules_hint(happy_is_en() ? 'By sending this in' : 'Door dit in te dienen') ?>
                <div class="page-actions">
                    <button type="submit" class="button">Foto indienen</button>
                    <a class="reset-link" href="/portal">Terug naar het portaal</a>
                </div>
            </form>
        <?php else: ?>
            <p class="muted">Je hebt het maximum bereikt. Verwijder een foto om een andere te plaatsen.</p>
            <p><a class="reset-link" href="/portal">Terug naar het portaal</a></p>
        <?php endif; ?>
    </div>
</section>
    <?php
    return (string) ob_get_clean();
}

/** What an owner agrees to. Keep in line with the privacy page. */
function happy_photo_consent_text(): string
{
    return 'Ik heb deze foto zelf gemaakt of heb toestemming van de maker. HappyAlmere mag hem bij deze vermelding tonen totdat ik hem verwijder. Mensen die herkenbaar op de foto staan, vinden dat goed.';
}

function view_moderation_photos(array $photos): string
{
    $waiting = array_filter($photos, static fn(array $p): bool => $p['status'] === 'pending');
    $live = array_filter($photos, static fn(array $p): bool => $p['status'] === 'approved');
    $card = static function (array $photo): string {
        $id = (int) $photo['id'];
        $title = (string) ($photo['entry_title'] ?? $photo['entry_slug']);
        $form = static fn(string $verb, string $label, string $class, string $hint): string => '<form method="post" action="/admin/moderatie/foto/' . $id . '/' . $verb . '" class="mod-form">'
            . '<input type="hidden" name="_csrf" value="' . e(happy_csrf_token()) . '">'
            . '<input type="text" name="moderatorNote" maxlength="400"' . ($verb === 'afwijzen' ? ' required' : '') . ' aria-label="' . e($hint) . '" placeholder="' . e($hint) . '">'
            . '<button type="submit" class="' . $class . '">' . $label . '</button></form>';
        $pending = $photo['status'] === 'pending';
        return '<article class="info-card portal-item"><h3><a href="/ontdek/' . rawurlencode((string) $photo['entry_slug']) . '">' . e($title) . '</a></h3>'
            . view_photo_img($photo)
            . '<p>Omschrijving: ' . e($photo['alt_text']) . '</p>'
            . ((int) $photo['still_owner'] === 1 ? '' : '<p class="alert-error">De indiener is geen eigenaar meer van deze plek. Bezoekers zien deze foto niet.</p>')
            . '<div class="mod-actions">'
            . ($pending ? $form('goedkeuren', 'Goedkeuren', 'button', 'Notitie bij goedkeuring') : '')
            . $form('afwijzen', $pending ? 'Afwijzen' : 'Van de site halen', 'button-danger', 'Reden (zichtbaar voor eigenaar)')
            . '</div></article>';
    };
    ob_start();
    ?>
    <section class="section">
        <div class="section-head"><h2>Foto's van eigenaren</h2><span class="tag"><?= count($waiting) ?></span></div>
        <p class="muted">Let op herkenbare mensen, vooral kinderen, en op kentekens. Bij afwijzen wordt de foto gewist.</p>
        <?php if ($waiting === []): ?><p class="muted">Geen openstaande foto's op dit moment.</p><?php endif; ?>
        <div class="portal-list"><?= implode('', array_map($card, $waiting)) ?></div>
        <?php if ($live !== []): ?>
            <details><summary>Goedgekeurde foto's (<?= count($live) ?>)</summary>
                <div class="portal-list"><?= implode('', array_map($card, $live)) ?></div>
            </details>
        <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}
