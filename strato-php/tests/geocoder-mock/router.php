<?php
declare(strict_types=1);

// Test double for the PDOK address lookup. Knows two addresses; "9999ZZ" acts as an outage.
$query = (string) ($_GET['q'] ?? '');
if (str_starts_with($query, '9999ZZ')) {
    http_response_code(503);
    exit('Service unavailable');
}
header('Content-Type: application/json');
$near = ['postcode' => '1363AB', 'huisnummer' => 11, 'centroide_ll' => 'POINT(5.2 52.4)'];
$exact = ['postcode' => '1363AB', 'huisnummer' => 1, 'centroide_ll' => 'POINT(5.15 52.35)'];
// A street whose name ends in a number, as in the real register.
$numbered = static fn(int $number, string $point): array => ['straatnaam' => 'Markerkant 10', 'postcode' => '1316AD', 'huisnummer' => $number, 'centroide_ll' => $point];
echo json_encode(['response' => ['docs' => match ($query) {
    '1363AB 1' => [$near, $exact],
    '1316AD 10 30' => [$numbered(10, 'POINT(5.3 52.3)'), $numbered(30, 'POINT(5.21 52.38)')],
    default => [$near],
}]]);
