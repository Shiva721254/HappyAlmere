<?php
declare(strict_types=1);

// Test double for the PDOK address lookup. Knows one address; "9999ZZ" acts as an outage.
$query = (string) ($_GET['q'] ?? '');
if (str_starts_with($query, '9999ZZ')) {
    http_response_code(503);
    exit('Service unavailable');
}
header('Content-Type: application/json');
$near = ['postcode' => '1363AB', 'huisnummer' => 11, 'centroide_ll' => 'POINT(5.2 52.4)'];
$exact = ['postcode' => '1363AB', 'huisnummer' => 1, 'centroide_ll' => 'POINT(5.15 52.35)'];
echo json_encode(['response' => ['docs' => $query === '1363AB 1' ? [$near, $exact] : [$near]]]);
