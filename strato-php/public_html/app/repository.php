<?php
declare(strict_types=1);

/**
 * PDO repository layer (100% prepared statements, zero SQL interpolation).
 */

function repo_list_districts(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT DISTINCT district FROM discovery_entries WHERE city_slug = ? AND is_published = 1 ORDER BY district ASC');
    $stmt->execute([happy_city_slug()]);
    return array_column($stmt->fetchAll(), 'district');
}

function repo_search_entries(PDO $pdo, ?string $category, ?string $district, ?string $query, array $flags = [], bool $allowFuzzy = true): array
{
    $where = ['city_slug = ?', 'is_published = 1'];
    $params = [happy_city_slug()];

    if ($category !== null && $category !== '') {
        $where[] = 'category = ?';
        $params[] = $category;
    }

    if ($district !== null && $district !== '') {
        $where[] = 'district = ?';
        $params[] = $district;
    }

    if (!empty($flags['free'])) {
        $where[] = 'is_free_entry = 1';
    }
    if (!empty($flags['family'])) {
        $where[] = 'is_family_friendly = 1';
    }
    if (!empty($flags['accessible'])) {
        $where[] = 'is_wheelchair_accessible = 1';
    }

    if ($query !== null && $query !== '') {
        $tokens = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = array_slice($tokens, 0, 5);
        foreach ($tokens as $tok) {
            $esc = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $tok);
            $patterns = ['%' . $esc . '%'];

            $lower = mb_strtolower($tok, 'UTF-8');
            if (mb_strlen($lower, 'UTF-8') >= 5 && str_ends_with($lower, 'en')) {
                $stem = mb_substr($lower, 0, mb_strlen($lower, 'UTF-8') - 2, 'UTF-8');
                $stemLen = mb_strlen($stem, 'UTF-8');
                if ($stemLen >= 4 && mb_substr($stem, -1, 1, 'UTF-8') === mb_substr($stem, -2, 1, 'UTF-8')) {
                    $stem = mb_substr($stem, 0, $stemLen - 1, 'UTF-8');
                }
                if (mb_strlen($stem, 'UTF-8') >= 4) {
                    $patterns[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $stem) . '%';
                }
            } elseif (mb_strlen($lower, 'UTF-8') >= 6 && str_ends_with($lower, 'ing')) {
                $stem = mb_substr($lower, 0, mb_strlen($lower, 'UTF-8') - 3, 'UTF-8');
                $stemLen = mb_strlen($stem, 'UTF-8');
                if ($stemLen >= 4 && mb_substr($stem, -1, 1, 'UTF-8') === mb_substr($stem, -2, 1, 'UTF-8')) {
                    $stem = mb_substr($stem, 0, $stemLen - 1, 'UTF-8');
                }
                if (mb_strlen($stem, 'UTF-8') >= 4) {
                    $patterns[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $stem) . '%';
                }
            } elseif (mb_strlen($lower, 'UTF-8') >= 5 && str_ends_with($lower, 's') && !str_ends_with($lower, 'ss')) {
                $stem = mb_substr($lower, 0, mb_strlen($lower, 'UTF-8') - 1, 'UTF-8');
                $patterns[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $stem) . '%';
            }

            $orParts = [];
            foreach ($patterns as $pat) {
                $orParts[] = '(title LIKE ? OR description LIKE ? OR title_en LIKE ? OR description_en LIKE ? OR district LIKE ? OR category LIKE ?)';
                $params[] = $pat;
                $params[] = $pat;
                $params[] = $pat;
                $params[] = $pat;
                $params[] = $pat;
                $params[] = $pat;
            }
            $where[] = '(' . implode(' OR ', $orParts) . ')';
        }
    }

    $sql = 'SELECT id, slug, category, title, description, title_en, description_en, district, '
        . 'street_address, postal_code, opening_hours_note, opening_hours_note_en, '
        . 'is_free_entry, is_family_friendly, is_wheelchair_accessible, '
        . 'partner_tier, partner_until, partner_tagline, partner_tagline_en, partner_cta_label '
        . 'FROM discovery_entries '
        . 'WHERE ' . implode(' AND ', $where)
        . ' ORDER BY id ASC LIMIT 250';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    if (count($rows) > 0 || $query === null || trim($query) === '' || !$allowFuzzy) {
        return $rows;
    }

    // Typo-tolerant fuzzy fallback (Levenshtein, zero JS, < 2ms for ~100-250 city spots)
    return repo_fuzzy_search_entries($pdo, $category, $district, $query, $flags);
}

function repo_fuzzy_search_entries(PDO $pdo, ?string $category, ?string $district, string $query, array $flags = []): array
{
    $rawTokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($query), 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $tokens = array_values(array_filter(array_slice($rawTokens, 0, 5), static fn(string $t): bool => strlen($t) >= 4));
    if (count($tokens) === 0) {
        return [];
    }

    $where = ['city_slug = ?', 'is_published = 1'];
    $params = [happy_city_slug()];
    if ($category !== null && $category !== '') {
        $where[] = 'category = ?';
        $params[] = $category;
    }
    if ($district !== null && $district !== '') {
        $where[] = 'district = ?';
        $params[] = $district;
    }
    if (!empty($flags['free'])) {
        $where[] = 'is_free_entry = 1';
    }
    if (!empty($flags['family'])) {
        $where[] = 'is_family_friendly = 1';
    }
    if (!empty($flags['accessible'])) {
        $where[] = 'is_wheelchair_accessible = 1';
    }

    $sql = 'SELECT id, slug, category, title, description, title_en, description_en, district, '
        . 'street_address, postal_code, opening_hours_note, opening_hours_note_en, '
        . 'is_free_entry, is_family_friendly, is_wheelchair_accessible, '
        . 'partner_tier, partner_until, partner_tagline, partner_tagline_en, partner_cta_label '
        . 'FROM discovery_entries WHERE ' . implode(' AND ', $where) . ' ORDER BY id ASC LIMIT 250';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $candidates = $stmt->fetchAll();

    $scored = [];
    foreach ($candidates as $row) {
        $titleText = mb_strtolower(
            ($row['title'] ?? '') . ' ' . ($row['title_en'] ?? '') . ' ' . str_replace('-', ' ', (string) ($row['slug'] ?? '')),
            'UTF-8'
        );
        $bodyText = mb_strtolower(
            ($row['district'] ?? '') . ' ' . ($row['description'] ?? '') . ' ' . ($row['description_en'] ?? ''),
            'UTF-8'
        );
        $titleWords = array_unique(preg_split('/[^\p{L}\p{N}]+/u', $titleText, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $bodyWords = array_unique(preg_split('/[^\p{L}\p{N}]+/u', $bodyText, -1, PREG_SPLIT_NO_EMPTY) ?: []);

        $totalScore = 0;
        $allMatched = true;
        foreach ($tokens as $tok) {
            $tokLen = strlen($tok);
            // Two edits only from 8 letters: at 7 letters two edits turn one word into another
            // ("bowling" -> "boating" matched the Havenkom marina). Typos like "ratoplan" (8)
            // or "almre" (5) need one edit and still match.
            $maxDist = $tokLen >= 8 ? 2 : 1;
            $best = 99;

            // An exact substring counts as a match, like the SQL LIKE search does. Dutch compounds
            // need this: "strand" is inside the single word "almeerderstrand", which whole-word
            // Levenshtein alone never matches (so "almre strand" found nothing before).
            if (str_contains($titleText, $tok)) {
                $totalScore += 0;
                continue;
            }
            if (str_contains($bodyText, $tok)) {
                $best = 3;
            }

            foreach ($titleWords as $w) {
                if (abs(strlen($w) - $tokLen) > $maxDist) {
                    continue;
                }
                $d = levenshtein($tok, $w);
                if ($d <= $maxDist && $d < $best) {
                    $best = $d;
                    if ($best === 0) {
                        break;
                    }
                }
            }
            if ($best > $maxDist) {
                foreach ($bodyWords as $w) {
                    if (abs(strlen($w) - $tokLen) > $maxDist) {
                        continue;
                    }
                    $d = levenshtein($tok, $w);
                    if ($d <= $maxDist && ($d + 3) < $best) {
                        $best = $d + 3;
                    }
                }
            }

            if ($best > $maxDist + 3) {
                $allMatched = false;
                break;
            }
            $totalScore += $best;
        }

        if ($allMatched) {
            $scored[] = ['score' => $totalScore, 'row' => $row];
        }
    }

    usort($scored, static fn(array $a, array $b): int => $a['score'] <=> $b['score']);
    return array_map(static fn(array $s): array => $s['row'], $scored);
}

function repo_find_entry_by_slug(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, slug, category, title, description, title_en, description_en, district, '
        . 'owner_user_id, owner_verified_at, street_address, postal_code, '
        . 'opening_hours_note, opening_hours_note_en, is_free_entry, is_family_friendly, is_wheelchair_accessible, '
        . 'partner_tier, partner_until, partner_tagline, partner_tagline_en, partner_cta_label '
        . 'FROM discovery_entries WHERE city_slug = ? AND slug = ? AND is_published = 1 LIMIT 1'
    );
    $stmt->execute([happy_city_slug(), $slug]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function repo_related_entries(PDO $pdo, string $category, string $excludeSlug, int $limit = 3): array
{
    $stmt = $pdo->prepare(
        'SELECT id, slug, category, title, description, title_en, description_en, district, '
        . 'partner_tier, partner_until FROM discovery_entries '
        . 'WHERE city_slug = ? AND is_published = 1 AND category = ? AND slug <> ? ORDER BY id ASC LIMIT ?'
    );
    $stmt->bindValue(1, happy_city_slug(), PDO::PARAM_STR);
    $stmt->bindValue(2, $category, PDO::PARAM_STR);
    $stmt->bindValue(3, $excludeSlug, PDO::PARAM_STR);
    $stmt->bindValue(4, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function repo_all_published_slugs(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT slug FROM discovery_entries WHERE city_slug = ? AND is_published = 1 ORDER BY id ASC LIMIT 1000');
    $stmt->execute([happy_city_slug()]);
    return array_column($stmt->fetchAll(), 'slug');
}

function repo_is_favorite(PDO $pdo, int $userId, string $slug): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM user_favorites WHERE user_id = ? AND entry_slug = ? LIMIT 1');
    $stmt->execute([$userId, $slug]);
    return (bool) $stmt->fetchColumn();
}

function repo_toggle_favorite(PDO $pdo, int $userId, string $slug): bool
{
    if (repo_is_favorite($pdo, $userId, $slug)) {
        $pdo->prepare('DELETE FROM user_favorites WHERE user_id = ? AND entry_slug = ?')->execute([$userId, $slug]);
        return false;
    }
    $pdo->prepare('INSERT IGNORE INTO user_favorites (user_id, entry_slug) VALUES (?, ?)')->execute([$userId, $slug]);
    return true;
}

function repo_user_favorites(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT d.id, d.slug, d.category, d.title, d.description, d.title_en, d.description_en, d.district '
        . 'FROM user_favorites f '
        . 'INNER JOIN discovery_entries d ON d.slug = f.entry_slug AND d.is_published = 1 '
        . 'WHERE f.user_id = ? ORDER BY f.created_at DESC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function repo_record_audit(PDO $pdo, ?int $actorUserId, string $action, string $summary): void
{
    $pdo->prepare('INSERT INTO portal_audit_events (actor_user_id, action, summary) VALUES (?, ?, ?)')
        ->execute([$actorUserId, substr($action, 0, 60), substr($summary, 0, 300)]);
}

/**
 * Deletes an account. Foreign keys remove what belongs to it (favourites, requests, photos) and keep
 * orders, invoices and events without the link. The audit line does not say whose account it was.
 */
function repo_delete_account(PDO $pdo, int $userId, string $action, string $summary): void
{
    repo_record_audit($pdo, null, $action, $summary);
    $pdo->prepare('UPDATE discovery_entries SET owner_user_id = NULL, owner_verified_at = NULL WHERE owner_user_id = ?')->execute([$userId]);
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
}

function happy_submission_extra_columns(PDO $pdo): string
{
    return happy_schema_has($pdo, '19_event_times_and_details') ? ', street_address, postal_code, opening_hours_note' : '';
}

function repo_user_submissions(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, title, category, district, description, official_domain, contact_note, status, moderator_note, published_slug, created_at' . happy_submission_extra_columns($pdo) . ' '
        . 'FROM business_submissions WHERE user_id = ? ORDER BY created_at DESC LIMIT 50'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function repo_user_claims(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, entry_slug, claimant_role, proposed_changes, status, moderator_note, created_at '
        . 'FROM business_claims WHERE user_id = ? ORDER BY created_at DESC LIMIT 50'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function repo_create_submission(
    PDO $pdo,
    int $userId,
    string $title,
    string $category,
    string $district,
    string $description,
    ?string $officialDomain,
    ?string $contactNote,
    array $details = []
): int {
    $stmt = $pdo->prepare(
        'INSERT INTO business_submissions (user_id, title, category, district, description, official_domain, contact_note, status) '
        . "VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')"
    );
    $stmt->execute([$userId, $title, $category, $district, $description, $officialDomain, $contactNote]);
    $id = (int) $pdo->lastInsertId();
    if ($details !== []) {
        $pdo->prepare('UPDATE business_submissions SET street_address = ?, postal_code = ?, opening_hours_note = ? WHERE id = ?')
            ->execute([$details['streetAddress'] ?: null, $details['postalCode'] ?: null, $details['openingHoursNote'] ?: null, $id]);
    }
    repo_record_audit($pdo, $userId, 'submission.created', 'Nieuwe plek aangemeld: ' . $title . ' (' . $district . ')');
    return $id;
}

function repo_withdraw_submission(PDO $pdo, int $id, int $userId): bool
{
    $stmt = $pdo->prepare("UPDATE business_submissions SET status = 'withdrawn', reviewed_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ? AND status = 'pending'");
    $stmt->execute([$id, $userId]);
    $ok = $stmt->rowCount() > 0;
    if ($ok) {
        repo_record_audit($pdo, $userId, 'submission.withdrawn', 'Aanmelding #' . $id . ' ingetrokken door indiener.');
    }
    return $ok;
}

function repo_create_claim(PDO $pdo, int $userId, string $slug, string $role, string $proposedChanges): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO business_claims (user_id, entry_slug, claimant_role, proposed_changes, status) '
        . "VALUES (?, ?, ?, ?, 'pending')"
    );
    $stmt->execute([$userId, $slug, $role, $proposedChanges]);
    $id = (int) $pdo->lastInsertId();
    repo_record_audit($pdo, $userId, 'claim.created', 'Claim/wijziging ingediend voor ' . $slug);
    return $id;
}

function repo_withdraw_claim(PDO $pdo, int $id, int $userId): bool
{
    $stmt = $pdo->prepare("UPDATE business_claims SET status = 'withdrawn', reviewed_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ? AND status = 'pending'");
    $stmt->execute([$id, $userId]);
    $ok = $stmt->rowCount() > 0;
    if ($ok) {
        repo_record_audit($pdo, $userId, 'claim.withdrawn', 'Claim #' . $id . ' ingetrokken door indiener.');
    }
    return $ok;
}

function repo_pending_submissions(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT id, user_id, title, category, district, description, official_domain, contact_note, created_at' . happy_submission_extra_columns($pdo) . ' '
        . "FROM business_submissions WHERE status = 'pending' ORDER BY created_at ASC LIMIT 100"
    );
    return $stmt->fetchAll();
}

function repo_pending_claims(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT c.id, c.user_id, c.entry_slug, c.claimant_role, c.proposed_changes, c.created_at, '
        . 'u.email AS sender_email, d.owner_user_id, o.email AS owner_email '
        . 'FROM business_claims c JOIN users u ON u.id = c.user_id '
        . 'LEFT JOIN discovery_entries d ON d.slug = c.entry_slug LEFT JOIN users o ON o.id = d.owner_user_id '
        . "WHERE c.status = 'pending' ORDER BY c.created_at ASC LIMIT 100"
    );
    return $stmt->fetchAll();
}

function repo_recent_audit_events(PDO $pdo, int $limit = 30): array
{
    $stmt = $pdo->prepare('SELECT action, summary, created_at FROM portal_audit_events ORDER BY id DESC LIMIT ?');
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function repo_approve_submission(PDO $pdo, int $id, int $adminUserId, ?string $note): ?string
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM business_submissions WHERE id = ? AND status = 'pending' FOR UPDATE");
        $stmt->execute([$id]);
        $sub = $stmt->fetch();
        if (!$sub) {
            $pdo->rollBack();
            return null;
        }

        $baseSlug = happy_slugify((string) $sub['title']);
        $slug = $baseSlug;
        $suffix = 2;
        while (true) {
            $check = $pdo->prepare('SELECT 1 FROM discovery_entries WHERE slug = ? LIMIT 1');
            $check->execute([$slug]);
            if (!$check->fetchColumn()) {
                break;
            }
            $slug = substr($baseSlug, 0, 88) . '-' . $suffix;
            $suffix++;
        }

        $desc = trim((string) $sub['description']);
        $domain = trim((string) ($sub['official_domain'] ?? ''));
        if ($domain !== '' && happy_is_valid_public_domain($domain)) {
            $desc = rtrim($desc, '.') . '. Bron: ' . strtolower($domain) . '.';
        }

        $pdo->prepare(
            'INSERT INTO discovery_entries (slug, category, title, description, district, is_published, owner_user_id, owner_verified_at, street_address, postal_code, opening_hours_note) '
            . 'VALUES (?, ?, ?, ?, ?, 1, ?, UTC_TIMESTAMP(), ?, ?, ?)'
        )->execute([$slug, $sub['category'], $sub['title'], $desc, $sub['district'], (int) $sub['user_id'], $sub['street_address'] ?? null, $sub['postal_code'] ?? null, $sub['opening_hours_note'] ?? null]);

        $pdo->prepare(
            "UPDATE business_submissions SET status = 'approved', moderator_note = ?, published_slug = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ?"
        )->execute([$note !== '' ? $note : null, $slug, $id]);

        repo_record_audit($pdo, $adminUserId, 'submission.approved', 'Goedgekeurd en gepubliceerd: ' . $sub['title'] . ' -> /ontdek/' . $slug);
        $pdo->commit();
        return $slug;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function repo_reject_submission(PDO $pdo, int $id, int $adminUserId, ?string $note): bool
{
    $stmt = $pdo->prepare(
        "UPDATE business_submissions SET status = 'rejected', moderator_note = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'pending'"
    );
    $stmt->execute([$note !== '' ? $note : null, $id]);
    $ok = $stmt->rowCount() > 0;
    if ($ok) {
        repo_record_audit($pdo, $adminUserId, 'submission.rejected', 'Aanmelding #' . $id . ' afgewezen.');
    }
    return $ok;
}

/**
 * Approves or rejects a request. Approving changes the owner only with $makeOwner, and takes a listing
 * from another owner only with $replaceOwner as well. A correction is approved without $makeOwner.
 */
function repo_decide_claim(PDO $pdo, int $id, int $adminUserId, string $decision, ?string $note, bool $makeOwner = false, bool $replaceOwner = false): bool
{
    if (!in_array($decision, ['approved', 'rejected'], true)) {
        return false;
    }
    $pdo->beginTransaction();
    try {
        $sel = $pdo->prepare("SELECT id, user_id, entry_slug FROM business_claims WHERE id = ? AND status = 'pending' FOR UPDATE");
        $sel->execute([$id]);
        $claim = $sel->fetch();
        if (!$claim) {
            $pdo->rollBack();
            return false;
        }
        $makeOwner = $makeOwner && $decision === 'approved';
        if ($makeOwner) {
            $own = $pdo->prepare('SELECT owner_user_id FROM discovery_entries WHERE slug = ? FOR UPDATE');
            $own->execute([(string) $claim['entry_slug']]);
            $ownerId = $own->fetchColumn();
            if ($ownerId !== false && $ownerId !== null && (int) $ownerId !== (int) $claim['user_id'] && !$replaceOwner) {
                $pdo->rollBack();
                return false;
            }
        }

        $stmt = $pdo->prepare(
            "UPDATE business_claims SET status = ?, moderator_note = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$decision, $note !== '' ? $note : null, $id]);

        if ($makeOwner) {
            $pdo->prepare(
                'UPDATE discovery_entries SET owner_user_id = ?, owner_verified_at = UTC_TIMESTAMP() WHERE slug = ?'
            )->execute([(int) $claim['user_id'], (string) $claim['entry_slug']]);
            repo_record_audit(
                $pdo,
                $adminUserId,
                'claim.approved',
                'Claim #' . $id . ' goedgekeurd — eigenaar geverifieerd voor /ontdek/' . $claim['entry_slug']
            );
        } elseif ($decision === 'approved') {
            repo_record_audit($pdo, $adminUserId, 'claim.handled', 'Verzoek #' . $id . ' verwerkt voor /ontdek/' . $claim['entry_slug'] . ', eigenaar niet gewijzigd');
        } else {
            repo_record_audit($pdo, $adminUserId, 'claim.rejected', 'Claim #' . $id . ' afgewezen voor /ontdek/' . $claim['entry_slug']);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function repo_admin_list_entries(PDO $pdo, ?string $query, string $visibility = 'all'): array
{
    $where = ['1=1'];
    $params = [];

    if ($visibility === 'published') {
        $where[] = 'is_published = 1';
    } elseif ($visibility === 'hidden') {
        $where[] = 'is_published = 0';
    }

    if ($query !== null && $query !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $where[] = '(title LIKE ? OR slug LIKE ? OR district LIKE ? OR category LIKE ?)';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql = 'SELECT id, slug, category, title, description, district, is_published, created_at '
        . 'FROM discovery_entries WHERE ' . implode(' AND ', $where)
        . ' ORDER BY is_published DESC, id DESC LIMIT 250';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function repo_admin_find_entry(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, slug, category, title, description, title_en, description_en, district, is_published, '
        . 'owner_user_id, owner_verified_at, street_address, postal_code, '
        . 'opening_hours_note, opening_hours_note_en, is_free_entry, is_family_friendly, is_wheelchair_accessible, '
        . 'partner_tier, partner_until, partner_tagline, partner_tagline_en, partner_cta_label '
        . 'FROM discovery_entries WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function repo_admin_unlink_owner(PDO $pdo, int $adminUserId, int $entryId): bool
{
    $stmt = $pdo->prepare('UPDATE discovery_entries SET owner_user_id = NULL, owner_verified_at = NULL WHERE id = ? AND owner_user_id IS NOT NULL');
    $stmt->execute([$entryId]);
    $ok = $stmt->rowCount() > 0;
    if ($ok) {
        repo_record_audit($pdo, $adminUserId, 'owner.unlinked', 'Geverifieerde eigenaar losgekoppeld van vermelding #' . $entryId);
    }
    return $ok;
}

function repo_admin_compose_description(string $cleanDescription, ?string $officialDomain, string $marker = 'Bron'): string
{
    $clean = trim($cleanDescription);
    if ($clean === '') {
        return '';
    }
    $domain = trim((string) ($officialDomain ?? ''));
    if ($domain !== '' && happy_is_valid_public_domain($domain)) {
        return rtrim($clean, '.') . '. ' . $marker . ': ' . strtolower($domain) . '.';
    }
    return $clean;
}

function repo_admin_create_entry(
    PDO $pdo,
    int $adminUserId,
    string $title,
    string $category,
    string $district,
    string $cleanDescription,
    ?string $officialDomain,
    bool $isPublished,
    ?string $titleEn = null,
    ?string $cleanDescriptionEn = null,
    array $practical = []
): string {
    $baseSlug = happy_slugify($title);
    $slug = $baseSlug;
    $suffix = 2;
    while (true) {
        $check = $pdo->prepare('SELECT 1 FROM discovery_entries WHERE slug = ? LIMIT 1');
        $check->execute([$slug]);
        if (!$check->fetchColumn()) {
            break;
        }
        $slug = substr($baseSlug, 0, 88) . '-' . $suffix;
        $suffix++;
    }

    $fullDesc = repo_admin_compose_description($cleanDescription, $officialDomain, 'Bron');
    $titleEnVal = ($titleEn !== null && trim($titleEn) !== '') ? trim($titleEn) : null;
    $descEnVal = ($cleanDescriptionEn !== null && trim($cleanDescriptionEn) !== '')
        ? repo_admin_compose_description($cleanDescriptionEn, $officialDomain, 'Source')
        : null;
    $streetVal = trim((string) ($practical['streetAddress'] ?? '')) ?: null;
    $postalVal = trim((string) ($practical['postalCode'] ?? '')) ?: null;
    $hoursVal = trim((string) ($practical['openingHoursNote'] ?? '')) ?: null;
    $hoursEnVal = trim((string) ($practical['openingHoursNoteEn'] ?? '')) ?: null;
    $freeVal = !empty($practical['isFreeEntry']) ? 1 : 0;
    $famVal = !empty($practical['isFamilyFriendly']) ? 1 : 0;
    $accVal = !empty($practical['isWheelchairAccessible']) ? 1 : 0;

    $pdo->prepare(
        'INSERT INTO discovery_entries (slug, category, title, description, title_en, description_en, district, is_published, '
        . 'street_address, postal_code, opening_hours_note, opening_hours_note_en, is_free_entry, is_family_friendly, is_wheelchair_accessible) '
        . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $slug, $category, $title, $fullDesc, $titleEnVal, $descEnVal, $district, $isPublished ? 1 : 0,
        $streetVal, $postalVal, $hoursVal, $hoursEnVal, $freeVal, $famVal, $accVal,
    ]);

    repo_record_audit($pdo, $adminUserId, 'entry.created', 'Plek toegevoegd door beheerder: ' . $title . ' (/ontdek/' . $slug . ')');
    return $slug;
}

function repo_admin_update_entry(
    PDO $pdo,
    int $adminUserId,
    int $id,
    string $title,
    string $category,
    string $district,
    string $cleanDescription,
    ?string $officialDomain,
    bool $isPublished,
    ?string $titleEn = null,
    ?string $cleanDescriptionEn = null,
    array $practical = []
): bool {
    $fullDesc = repo_admin_compose_description($cleanDescription, $officialDomain, 'Bron');
    $titleEnVal = ($titleEn !== null && trim($titleEn) !== '') ? trim($titleEn) : null;
    $descEnVal = ($cleanDescriptionEn !== null && trim($cleanDescriptionEn) !== '')
        ? repo_admin_compose_description($cleanDescriptionEn, $officialDomain, 'Source')
        : null;
    $streetVal = trim((string) ($practical['streetAddress'] ?? '')) ?: null;
    $postalVal = trim((string) ($practical['postalCode'] ?? '')) ?: null;
    $hoursVal = trim((string) ($practical['openingHoursNote'] ?? '')) ?: null;
    $hoursEnVal = trim((string) ($practical['openingHoursNoteEn'] ?? '')) ?: null;
    $freeVal = !empty($practical['isFreeEntry']) ? 1 : 0;
    $famVal = !empty($practical['isFamilyFriendly']) ? 1 : 0;
    $accVal = !empty($practical['isWheelchairAccessible']) ? 1 : 0;
    $rawTier = strtolower(trim((string) ($practical['partnerTier'] ?? 'free')));
    $tierVal = in_array($rawTier, ['free', 'supporter', 'featured'], true) ? $rawTier : 'free';
    $rawUntil = trim((string) ($practical['partnerUntil'] ?? ''));
    $untilVal = ($tierVal !== 'free' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawUntil)) ? $rawUntil : null;
    $tagNl = trim((string) ($practical['partnerTagline'] ?? '')) ?: null;
    $tagEn = trim((string) ($practical['partnerTaglineEn'] ?? '')) ?: null;
    $ctaVal = trim((string) ($practical['partnerCtaLabel'] ?? '')) ?: null;

    $stmt = $pdo->prepare(
        'UPDATE discovery_entries SET title = ?, category = ?, district = ?, description = ?, title_en = ?, description_en = ?, is_published = ?, '
        . 'street_address = ?, postal_code = ?, opening_hours_note = ?, opening_hours_note_en = ?, '
        . 'is_free_entry = ?, is_family_friendly = ?, is_wheelchair_accessible = ?, '
        . 'partner_tier = ?, partner_until = ?, partner_tagline = ?, partner_tagline_en = ?, partner_cta_label = ? WHERE id = ?'
    );
    $stmt->execute([
        $title, $category, $district, $fullDesc, $titleEnVal, $descEnVal, $isPublished ? 1 : 0,
        $streetVal, $postalVal, $hoursVal, $hoursEnVal, $freeVal, $famVal, $accVal,
        $tierVal, $untilVal, $tagNl, $tagEn, $ctaVal, $id,
    ]);
    repo_record_audit($pdo, $adminUserId, 'entry.updated', 'Plek #' . $id . ' bijgewerkt: ' . $title);
    return true;
}

function repo_admin_toggle_published(PDO $pdo, int $adminUserId, int $id): ?bool
{
    $entry = repo_admin_find_entry($pdo, $id);
    if ($entry === null) {
        return null;
    }
    $newState = ((int) $entry['is_published']) === 1 ? 0 : 1;
    $pdo->prepare('UPDATE discovery_entries SET is_published = ? WHERE id = ?')->execute([$newState, $id]);
    $action = $newState === 1 ? 'entry.published' : 'entry.unpublished';
    $verb = $newState === 1 ? 'gepubliceerd' : 'verborgen';
    repo_record_audit($pdo, $adminUserId, $action, 'Plek ' . $verb . ': ' . $entry['title'] . ' (' . $entry['slug'] . ')');
    return $newState === 1;
}

// --- Local Events Calendar (Auto-Expiring + Recurring) ---

function repo_list_active_events(PDO $pdo, ?string $category, ?string $district): array
{
    $where = [
        'city_slug = ?',
        "status = 'approved'",
        '(is_recurring_weekly = 1 OR COALESCE(ends_at, starts_at) >= UTC_TIMESTAMP())',
    ];
    $params = [happy_city_slug()];

    if ($category !== null && $category !== '') {
        $where[] = 'category = ?';
        $params[] = $category;
    }
    if ($district !== null && $district !== '') {
        $where[] = 'district = ?';
        $params[] = $district;
    }

    $sql = 'SELECT id, slug, title, title_en, description, description_en, category, district, '
        . 'venue_name, official_domain, starts_at, ends_at, is_recurring_weekly, recurrence_note_nl, recurrence_note_en' . happy_event_extra_columns($pdo) . ' '
        . 'FROM local_events WHERE ' . implode(' AND ', $where)
        . ' ORDER BY is_recurring_weekly ASC, starts_at ASC, id ASC LIMIT 100';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function repo_find_active_event_by_slug(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, slug, title, title_en, description, description_en, category, district, '
        . 'venue_name, official_domain, starts_at, ends_at, is_recurring_weekly, recurrence_note_nl, recurrence_note_en' . happy_event_extra_columns($pdo) . ' '
        . "FROM local_events WHERE city_slug = ? AND slug = ? AND status = 'approved' "
        . 'AND (is_recurring_weekly = 1 OR COALESCE(ends_at, starts_at) >= UTC_TIMESTAMP()) LIMIT 1'
    );
    $stmt->execute([happy_city_slug(), $slug]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function repo_all_active_event_slugs(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        "SELECT slug FROM local_events WHERE city_slug = ? AND status = 'approved' "
        . 'AND (is_recurring_weekly = 1 OR COALESCE(ends_at, starts_at) >= UTC_TIMESTAMP()) '
        . 'ORDER BY starts_at ASC LIMIT 500'
    );
    $stmt->execute([happy_city_slug()]);
    return array_column($stmt->fetchAll(), 'slug');
}

/** Stores the columns of happy_event_input() as a new event. Returns its slug. */
function repo_create_event(PDO $pdo, int $actorUserId, array $columns, string $status): string
{
    $baseSlug = happy_slugify($columns['title']);
    $slug = $baseSlug;
    $suffix = 2;
    while (true) {
        $check = $pdo->prepare('SELECT 1 FROM local_events WHERE slug = ? LIMIT 1');
        $check->execute([$slug]);
        if (!$check->fetchColumn()) {
            break;
        }
        $slug = substr($baseSlug, 0, 88) . '-' . $suffix;
        $suffix++;
    }

    $row = $columns + ['slug' => $slug, 'status' => $status, 'submitted_by_user_id' => $actorUserId];
    $pdo->prepare('INSERT INTO local_events (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')
        ->execute(array_values($row));

    repo_record_audit($pdo, $actorUserId, 'event.created', 'Agenda-item (' . $status . '): ' . $columns['title'] . ' -> /agenda/' . $slug);
    return $slug;
}

function repo_admin_list_events(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT id, slug, title, title_en, category, district, venue_name, starts_at, ends_at, '
        . 'is_recurring_weekly, recurrence_note_nl, recurrence_note_en, status, created_at' . happy_event_extra_columns($pdo) . ' '
        . "FROM local_events ORDER BY FIELD(status, 'pending', 'approved', 'hidden', 'rejected'), starts_at ASC LIMIT 200"
    );
    return $stmt->fetchAll();
}

/** A reason is kept only with a declined event. */
function repo_admin_set_event_status(PDO $pdo, int $adminUserId, int $id, string $newStatus, string $reason = ''): bool
{
    if (!in_array($newStatus, ['approved', 'rejected', 'hidden'], true)) {
        return false;
    }
    if (happy_schema_has($pdo, '19_event_times_and_details')) {
        $stmt = $pdo->prepare('UPDATE local_events SET status = ?, moderator_note = ? WHERE id = ?');
        $stmt->execute([$newStatus, $newStatus === 'rejected' && $reason !== '' ? $reason : null, $id]);
    } else {
        $stmt = $pdo->prepare('UPDATE local_events SET status = ? WHERE id = ?');
        $stmt->execute([$newStatus, $id]);
    }
    $ok = $stmt->rowCount() > 0;
    if ($ok) {
        repo_record_audit($pdo, $adminUserId, 'event.' . $newStatus, 'Agenda-item #' . $id . ' -> ' . $newStatus);
    }
    return $ok;
}

// --- Privacy-First Cookieless Aggregate Insights (Zero IPs, Zero Cookies, Zero PII) ---

function repo_is_probable_bot(): bool
{
    $ua = strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') {
        return true;
    }
    return (bool) preg_match('/bot|crawl|spider|slurp|mediapartners|lighthouse|headless|pingdom|uptimerobot/i', $ua);
}

function repo_record_entry_view(PDO $pdo, string $slug, string $locale): void
{
    if (repo_is_probable_bot()) {
        return;
    }
    $loc = $locale === 'en' ? 'en' : 'nl';
    try {
        $pdo->prepare(
            'INSERT INTO entry_daily_stats (entry_slug, stat_date, locale, views, outbound_clicks) '
            . 'VALUES (?, UTC_DATE(), ?, 1, 0) '
            . 'ON DUPLICATE KEY UPDATE views = views + 1'
        )->execute([$slug, $loc]);
    } catch (Throwable) {
        // Best-effort aggregate metric; never disrupt public rendering
    }
}

function repo_record_outbound_click(PDO $pdo, string $slug, string $locale): void
{
    if (repo_is_probable_bot()) {
        return;
    }
    $loc = $locale === 'en' ? 'en' : 'nl';
    try {
        $pdo->prepare(
            'INSERT INTO entry_daily_stats (entry_slug, stat_date, locale, views, outbound_clicks) '
            . 'VALUES (?, UTC_DATE(), ?, 0, 1) '
            . 'ON DUPLICATE KEY UPDATE outbound_clicks = outbound_clicks + 1'
        )->execute([$slug, $loc]);
    } catch (Throwable) {
        // Best-effort aggregate metric; never block outbound redirect
    }
}

function repo_admin_insights_summary(PDO $pdo, int $days = 30): array
{
    $days = max(1, min(365, $days));
    $totStmt = $pdo->prepare(
        'SELECT '
        . 'COALESCE(SUM(views), 0) AS total_views, '
        . "COALESCE(SUM(CASE WHEN locale = 'nl' THEN views ELSE 0 END), 0) AS nl_views, "
        . "COALESCE(SUM(CASE WHEN locale = 'en' THEN views ELSE 0 END), 0) AS en_views, "
        . 'COALESCE(SUM(outbound_clicks), 0) AS total_clicks, '
        . 'COUNT(DISTINCT entry_slug) AS active_entries '
        . 'FROM entry_daily_stats WHERE stat_date >= (UTC_DATE() - INTERVAL ? DAY)'
    );
    $totStmt->bindValue(1, $days, PDO::PARAM_INT);
    $totStmt->execute();
    $totals = $totStmt->fetch() ?: [
        'total_views' => 0, 'nl_views' => 0, 'en_views' => 0, 'total_clicks' => 0, 'active_entries' => 0,
    ];

    $topStmt = $pdo->prepare(
        'SELECT s.entry_slug, COALESCE(d.title, s.entry_slug) AS title, COALESCE(d.district, \'\') AS district, '
        . "SUM(CASE WHEN s.locale = 'nl' THEN s.views ELSE 0 END) AS nl_views, "
        . "SUM(CASE WHEN s.locale = 'en' THEN s.views ELSE 0 END) AS en_views, "
        . 'SUM(s.views) AS total_views, '
        . 'SUM(s.outbound_clicks) AS total_clicks '
        . 'FROM entry_daily_stats s '
        . 'LEFT JOIN discovery_entries d ON d.slug = s.entry_slug '
        . 'WHERE s.stat_date >= (UTC_DATE() - INTERVAL ? DAY) '
        . 'GROUP BY s.entry_slug, d.title, d.district '
        . 'ORDER BY total_clicks DESC, total_views DESC LIMIT 100'
    );
    $topStmt->bindValue(1, $days, PDO::PARAM_INT);
    $topStmt->execute();

    return [
        'days' => $days,
        'totals' => $totals,
        'top_entries' => $topStmt->fetchAll(),
    ];
}

function repo_owner_listings_with_insights(PDO $pdo, int $ownerUserId, int $days = 30): array
{
    $days = max(1, min(365, $days));
    $stmt = $pdo->prepare(
        'SELECT d.id, d.slug, d.title, d.title_en, d.district, d.category, d.is_published, d.owner_verified_at, '
        . "COALESCE(SUM(CASE WHEN s.locale = 'nl' THEN s.views ELSE 0 END), 0) AS nl_views, "
        . "COALESCE(SUM(CASE WHEN s.locale = 'en' THEN s.views ELSE 0 END), 0) AS en_views, "
        . 'COALESCE(SUM(s.views), 0) AS total_views, '
        . 'COALESCE(SUM(s.outbound_clicks), 0) AS total_clicks '
        . 'FROM discovery_entries d '
        . 'LEFT JOIN entry_daily_stats s ON s.entry_slug = d.slug AND s.stat_date >= (UTC_DATE() - INTERVAL ? DAY) '
        . 'WHERE d.owner_user_id = ? '
        . 'GROUP BY d.id, d.slug, d.title, d.title_en, d.district, d.category, d.is_published, d.owner_verified_at '
        . 'ORDER BY total_clicks DESC, total_views DESC, d.id DESC LIMIT 50'
    );
    $stmt->bindValue(1, $days, PDO::PARAM_INT);
    $stmt->bindValue(2, $ownerUserId, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

// --- Anonymous Quick Community Correction Tips (Zero PII, Rate-Limited + CSRF) ---

function repo_create_correction_tip(PDO $pdo, string $slug, string $tipType, string $message): int
{
    $allowed = ['hours', 'website', 'closed', 'update'];
    $safeType = in_array($tipType, $allowed, true) ? $tipType : 'update';
    $stmt = $pdo->prepare(
        "INSERT INTO listing_correction_tips (entry_slug, tip_type, message, status) VALUES (?, ?, ?, 'pending')"
    );
    $stmt->execute([$slug, $safeType, $message]);
    $id = (int) $pdo->lastInsertId();
    repo_record_audit($pdo, null, 'tip.created', 'Anonieme correctietip (' . $safeType . ') voor /ontdek/' . $slug);
    return $id;
}

function repo_pending_correction_tips(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT t.id, t.entry_slug, t.tip_type, t.message, t.created_at, COALESCE(d.title, t.entry_slug) AS entry_title '
        . 'FROM listing_correction_tips t '
        . 'LEFT JOIN discovery_entries d ON d.slug = t.entry_slug '
        . "WHERE t.status = 'pending' ORDER BY t.created_at ASC LIMIT 100"
    );
    return $stmt->fetchAll();
}

function repo_decide_correction_tip(PDO $pdo, int $id, int $adminUserId, string $decision, ?string $note): bool
{
    if (!in_array($decision, ['resolved', 'dismissed'], true)) {
        return false;
    }
    $stmt = $pdo->prepare(
        "UPDATE listing_correction_tips SET status = ?, moderator_note = ?, reviewed_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'pending'"
    );
    $stmt->execute([$decision, $note !== '' ? $note : null, $id]);
    $ok = $stmt->rowCount() > 0;
    if ($ok) {
        repo_record_audit($pdo, $adminUserId, 'tip.' . $decision, 'Correctietip #' . $id . ' -> ' . $decision);
    }
    return $ok;
}

// --- R4 Ethical Local Partner Tiers & Mollie/iDEAL-Ready Order Ledger ---

function repo_create_partner_order(
    PDO $pdo,
    int $userId,
    string $slug,
    string $tier,
    int $billingMonths,
    ?string $taglineNl,
    ?string $taglineEn,
    ?string $ctaLabel,
    ?string $notes,
    string $termsVersion
): array {
    $catalog = happy_partner_catalog();
    if (!isset($catalog[$tier])) {
        throw new InvalidArgumentException('Invalid partner tier');
    }
    $months = in_array($billingMonths, [3, 12], true) ? $billingMonths : 12;
    $amountCents = (int) $catalog[$tier]['prices_cents'][$months];
    $ref = 'HA-' . gmdate('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));

    $combinedNotes = trim((string) ($notes ?? ''));
    if ($taglineNl !== null && trim($taglineNl) !== '') {
        $combinedNotes = trim($combinedNotes . ' | NL: ' . trim($taglineNl), ' |');
    }
    if ($taglineEn !== null && trim($taglineEn) !== '') {
        $combinedNotes = trim($combinedNotes . ' | EN: ' . trim($taglineEn), ' |');
    }
    if ($ctaLabel !== null && trim($ctaLabel) !== '') {
        $combinedNotes = trim($combinedNotes . ' | CTA: ' . trim($ctaLabel), ' |');
    }
    $combinedNotes = $combinedNotes !== '' ? mb_substr($combinedNotes, 0, 400, 'UTF-8') : null;

    $stmt = $pdo->prepare(
        'INSERT INTO partner_orders (user_id, entry_slug, tier, billing_months, amount_cents, currency, status, provider, invoice_reference, notes) '
        . "VALUES (?, ?, ?, ?, ?, 'EUR', 'requested', 'manual', ?, ?)"
    );
    $stmt->execute([$userId, $slug, $tier, $months, $amountCents, $ref, $combinedNotes]);
    $orderId = (int) $pdo->lastInsertId();
    if (happy_schema_has($pdo, '14_privacy_retention')) {
        // P1 (G07): keep the invoice e-mail on the order itself, so the record survives account deletion.
        $pdo->prepare('UPDATE partner_orders SET customer_email = (SELECT email FROM users WHERE id = ?) WHERE id = ?')
            ->execute([$userId, $orderId]);
    }
    if (happy_schema_has($pdo, '24_order_terms')) {
        $pdo->prepare('UPDATE partner_orders SET terms_version = ? WHERE id = ?')->execute([$termsVersion, $orderId]);
    }

    // Keep the requested texts on the listing; visitors see them once the package is active. While a
    // package is active they would be public at once, so then they stay in the notes for the editors.
    if ($taglineNl || $taglineEn || $ctaLabel) {
        $pdo->prepare(
            'UPDATE discovery_entries SET '
            . 'partner_tagline = COALESCE(NULLIF(?, \'\'), partner_tagline), '
            . 'partner_tagline_en = COALESCE(NULLIF(?, \'\'), partner_tagline_en), '
            . 'partner_cta_label = COALESCE(NULLIF(?, \'\'), partner_cta_label) '
            . "WHERE slug = ? AND owner_user_id = ? AND (partner_tier = 'free' OR partner_until < UTC_DATE())"
        )->execute([trim((string) $taglineNl), trim((string) $taglineEn), trim((string) $ctaLabel), $slug, $userId]);
    }

    repo_record_audit($pdo, $userId, 'partner.requested', 'Partnerpakket ' . $tier . ' (' . $months . 'm, ' . $ref . ') aangevraagd voor /ontdek/' . $slug);
    return ['id' => $orderId, 'invoice_reference' => $ref, 'amount_cents' => $amountCents];
}

function repo_user_partner_orders(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT o.id, o.entry_slug, o.tier, o.billing_months, o.amount_cents, o.amount_gross_cents, o.currency, o.status, '
        . 'o.provider, o.invoice_reference, o.created_at, o.paid_at, o.activated_until, COALESCE(d.title, o.entry_slug) AS entry_title '
        . 'FROM partner_orders o LEFT JOIN discovery_entries d ON d.slug = o.entry_slug '
        . 'WHERE o.user_id = ? ORDER BY o.created_at DESC LIMIT 50'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function repo_admin_list_partner_orders(PDO $pdo): array
{
    // P1 (G07): an order outlives a deleted account; then the e-mail kept on the order is shown.
    $emailExpr = happy_schema_has($pdo, '14_privacy_retention')
        ? 'COALESCE(u.email, o.customer_email, \'\')'
        : 'COALESCE(u.email, \'\')';
    $stmt = $pdo->query(
        'SELECT o.id, o.user_id, o.entry_slug, o.tier, o.billing_months, o.amount_cents, o.currency, o.status, '
        . (happy_schema_has($pdo, '18_partner_invoices') ? 'o.billing_name, o.billing_street, o.billing_city, o.billing_vat_id, ' : '')
        . (happy_schema_has($pdo, '24_order_terms') ? 'o.terms_version, ' : '')
        . 'o.provider, o.provider_payment_id, o.invoice_reference, o.notes, o.created_at, o.paid_at, o.activated_until, '
        . 'COALESCE(d.title, o.entry_slug) AS entry_title, ' . $emailExpr . ' AS user_email '
        . 'FROM partner_orders o '
        . 'LEFT JOIN discovery_entries d ON d.slug = o.entry_slug '
        . 'LEFT JOIN users u ON u.id = o.user_id '
        . "ORDER BY FIELD(o.status, 'requested', 'paid', 'cancelled'), o.created_at DESC LIMIT 100"
    );
    return $stmt->fetchAll();
}

/** True when the given user is the verified owner of the listing (F5). */
function repo_user_owns_entry(PDO $pdo, int $userId, string $slug): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM discovery_entries WHERE slug = ? AND owner_user_id = ? AND owner_verified_at IS NOT NULL LIMIT 1');
    $stmt->execute([$slug, $userId]);
    return (bool) $stmt->fetchColumn();
}

/** Why this order cannot be activated now (Dutch, for administrators), or null when it can. */
function repo_partner_activation_problem(PDO $pdo, array $order): ?string
{
    if ($order['status'] !== 'requested') {
        return 'de bestelling is al betaald of geannuleerd.';
    }
    // F5: only activate when the requester still owns the listing. This also
    // covers orders created before the ownership check existed and listings
    // whose ownership changed between request and payment.
    if (!repo_user_owns_entry($pdo, (int) $order['user_id'], (string) $order['entry_slug'])) {
        return 'de klant is geen geverifieerde eigenaar meer van deze plek.';
    }
    $active = repo_active_partner_package($pdo, (string) $order['entry_slug']);
    if ($active !== null && $active['tier'] !== $order['tier']) {
        return 'er loopt al een ander pakket t/m ' . ($active['until'] ?? 'onbepaalde tijd') . '. Zet dat eerst op gratis bij Beheer plekken.';
    }
    return null;
}

/** The running package of a listing as ['tier' => .., 'until' => date or null], or null. */
function repo_active_partner_package(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare('SELECT partner_tier, partner_until FROM discovery_entries WHERE slug = ?');
    $stmt->execute([$slug]);
    $entry = $stmt->fetch();
    return $entry && happy_is_active_partner($entry) ? ['tier' => (string) $entry['partner_tier'], 'until' => $entry['partner_until']] : null;
}

function repo_admin_activate_partner_order(PDO $pdo, int $orderId, ?int $adminUserId, ?string $providerPaymentId = null): bool
{
    $pdo->beginTransaction();
    try {
        $sel = $pdo->prepare('SELECT * FROM partner_orders WHERE id = ? FOR UPDATE');
        $sel->execute([$orderId]);
        $ord = $sel->fetch();
        if (!$ord) {
            $pdo->rollBack();
            return false;
        }
        // Lock the listing too: two orders for it that are paid at the same moment must add up.
        $pdo->prepare('SELECT id FROM discovery_entries WHERE slug = ? FOR UPDATE')->execute([(string) $ord['entry_slug']]);
        if (repo_partner_activation_problem($pdo, $ord) !== null) {
            $pdo->rollBack();
            return false;
        }
        // A renewal starts where the running period ends, so the owner keeps the time already paid for.
        $months = max(1, min(24, (int) $ord['billing_months']));
        $active = repo_active_partner_package($pdo, (string) $ord['entry_slug']);
        $untilDate = happy_partner_period_end($active['until'] ?? gmdate('Y-m-d'), $months);
        $provider = $providerPaymentId ? 'mollie' : (string) $ord['provider'];

        $pdo->prepare(
            "UPDATE partner_orders SET status = 'paid', provider = ?, provider_payment_id = COALESCE(?, provider_payment_id), "
            . 'paid_at = UTC_TIMESTAMP(), activated_until = ? WHERE id = ?'
        )->execute([$provider, $providerPaymentId, $untilDate, $orderId]);

        $pdo->prepare(
            'UPDATE discovery_entries SET partner_tier = ?, partner_until = ? WHERE slug = ?'
        )->execute([(string) $ord['tier'], $untilDate, (string) $ord['entry_slug']]);

        repo_record_audit(
            $pdo,
            $adminUserId,
            'partner.activated',
            'Partnerpakket ' . $ord['tier'] . ' (' . $ord['invoice_reference'] . ') geactiveerd voor /ontdek/' . $ord['entry_slug'] . ' t/m ' . $untilDate
        );
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function repo_admin_cancel_partner_order(PDO $pdo, int $orderId, int $adminUserId): bool
{
    $pdo->beginTransaction();
    try {
        $sel = $pdo->prepare('SELECT * FROM partner_orders WHERE id = ? FOR UPDATE');
        $sel->execute([$orderId]);
        $ord = $sel->fetch();
        if (!$ord || $ord['status'] === 'cancelled') {
            $pdo->rollBack();
            return false;
        }
        $wasPaid = $ord['status'] === 'paid';
        $pdo->prepare("UPDATE partner_orders SET status = 'cancelled' WHERE id = ?")->execute([$orderId]);
        if ($wasPaid) {
            // Another paid order for the same listing keeps its package.
            $rest = $pdo->prepare("SELECT tier, activated_until FROM partner_orders WHERE entry_slug = ? AND status = 'paid' AND activated_until >= UTC_DATE() ORDER BY activated_until DESC LIMIT 1");
            $rest->execute([(string) $ord['entry_slug']]);
            $other = $rest->fetch();
            $pdo->prepare('UPDATE discovery_entries SET partner_tier = ?, partner_until = ? WHERE slug = ?')
                ->execute([$other ? $other['tier'] : 'free', $other ? $other['activated_until'] : null, (string) $ord['entry_slug']]);
        }
        repo_record_audit(
            $pdo,
            $adminUserId,
            'partner.cancelled',
            'Partnerpakket ' . $ord['invoice_reference'] . ' geannuleerd voor /ontdek/' . $ord['entry_slug']
        );
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/** The order, only when it belongs to the given user (IDOR-safe lookup for the owner portal). */
function repo_find_user_partner_order(PDO $pdo, int $orderId, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM partner_orders WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$orderId, $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Links a newly created Mollie payment (and the VAT-inclusive amount charged) to an open order. */
function repo_attach_mollie_payment(PDO $pdo, int $orderId, string $paymentId, int $grossCents): void
{
    $pdo->prepare(
        "UPDATE partner_orders SET provider = 'mollie', provider_payment_id = ?, amount_gross_cents = ? "
        . "WHERE id = ? AND status = 'requested'"
    )->execute([$paymentId, $grossCents, $orderId]);
    repo_record_audit($pdo, null, 'partner.payment_created', 'Mollie-betaling ' . $paymentId . ' aangemaakt voor partnerorder #' . $orderId);
}

function repo_find_partner_order_by_payment_id(PDO $pdo, string $paymentId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM partner_orders WHERE provider_payment_id = ? LIMIT 1');
    $stmt->execute([$paymentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// --- High-Intent Bilingual SEO Guides & Tag Collections ---

function repo_list_entries_by_tag(PDO $pdo, string $tagSlug, ?string $district = null): array
{
    $where = ['d.city_slug = ?', 'd.is_published = 1', 't.tag_slug = ?'];
    $params = [happy_city_slug(), $tagSlug];
    if ($district !== null && $district !== '') {
        $where[] = 'd.district = ?';
        $params[] = $district;
    }
    $sql = 'SELECT d.id, d.slug, d.category, d.title, d.description, d.title_en, d.description_en, d.district, '
        . 'd.street_address, d.postal_code, d.opening_hours_note, d.opening_hours_note_en, '
        . 'd.is_free_entry, d.is_family_friendly, d.is_wheelchair_accessible, '
        . 'd.partner_tier, d.partner_until, d.partner_tagline, d.partner_tagline_en, d.partner_cta_label '
        . 'FROM discovery_entries d '
        . 'INNER JOIN entry_tags t ON t.entry_slug = d.slug '
        . 'WHERE ' . implode(' AND ', $where) . ' '
        . 'ORDER BY d.id ASC LIMIT 120';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function repo_entry_tags(PDO $pdo, string $slug): array
{
    $stmt = $pdo->prepare('SELECT tag_slug FROM entry_tags WHERE entry_slug = ? ORDER BY tag_slug ASC');
    $stmt->execute([$slug]);
    return array_column($stmt->fetchAll(), 'tag_slug');
}

function repo_set_entry_tags(PDO $pdo, string $slug, array $tags): void
{
    $allowed = array_keys(happy_guide_catalog());
    $clean = [];
    foreach ($tags as $t) {
        $k = strtolower(trim((string) $t));
        if (in_array($k, $allowed, true)) {
            $clean[$k] = true;
        }
    }
    $pdo->prepare('DELETE FROM entry_tags WHERE entry_slug = ?')->execute([$slug]);
    if (count($clean) > 0) {
        $ins = $pdo->prepare('INSERT IGNORE INTO entry_tags (entry_slug, tag_slug) VALUES (?, ?)');
        foreach (array_keys($clean) as $tagKey) {
            $ins->execute([$slug, $tagKey]);
        }
    }
}

function repo_tag_counts(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT t.tag_slug, COUNT(*) AS cnt FROM entry_tags t '
        . 'INNER JOIN discovery_entries d ON d.slug = t.entry_slug '
        . 'WHERE d.city_slug = ? AND d.is_published = 1 GROUP BY t.tag_slug'
    );
    $stmt->execute([happy_city_slug()]);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(string) $row['tag_slug']] = (int) $row['cnt'];
    }
    return $out;
}

function repo_district_counts(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT district, COUNT(*) AS cnt FROM discovery_entries '
        . 'WHERE city_slug = ? AND is_published = 1 GROUP BY district'
    );
    $stmt->execute([happy_city_slug()]);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(string) $row['district']] = (int) $row['cnt'];
    }
    return $out;
}
