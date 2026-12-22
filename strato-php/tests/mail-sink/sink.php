<?php
declare(strict_types=1);
/**
 * Local test mailbox: accepts SMTP on port 2525 (plain) and 4650 (TLS, self-signed certificate) and
 * writes every message to /tmp/mail/<n>.eml. Nothing is ever delivered. Never use outside tests.
 */
@mkdir('/tmp/mail');
$confFile = '/tmp/openssl.cnf';
file_put_contents($confFile, "[req]\ndistinguished_name=dn\n[dn]\n[v3]\nsubjectAltName=DNS:mail-sink\nbasicConstraints=CA:TRUE\n");
$opts = ['config' => $confFile, 'x509_extensions' => 'v3', 'digest_alg' => 'sha256', 'private_key_bits' => 2048];
$key = openssl_pkey_new($opts);
$cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'mail-sink'], $key, $opts), null, $key, 2, $opts, 1);
openssl_x509_export($cert, $certPem);
openssl_pkey_export($key, $keyPem, null, $opts);
file_put_contents('/tmp/cert.pem', $certPem);
file_put_contents('/tmp/both.pem', $certPem . $keyPem);

$plain = stream_socket_server('tcp://0.0.0.0:2525');
$tls = stream_socket_server('tcp://0.0.0.0:4650', $e, $s, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
    stream_context_create(['ssl' => ['local_cert' => '/tmp/both.pem']]));
$count = 0;
while (true) {
    $read = [$plain, $tls];
    $w = $x = null;
    if (!stream_select($read, $w, $x, null)) {
        continue;
    }
    foreach ($read as $server) {
        $c = @stream_socket_accept($server, 1);
        if (!$c) {
            continue;
        }
        stream_set_timeout($c, 5);
        if ($server === $tls && !@stream_socket_enable_crypto($c, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
            fclose($c);
            continue;
        }
        $say = static fn(string $l) => fwrite($c, $l . "\r\n");
        $say('220 mail-sink');
        while (($line = fgets($c)) !== false) {
            $cmd = strtoupper(substr(rtrim($line), 0, 4));
            if ($cmd === 'EHLO') {
                fwrite($c, "250-mail-sink\r\n250 AUTH LOGIN\r\n");
            } elseif ($cmd === 'AUTH') {
                $say('334 VXNlcm5hbWU6');
                $u = base64_decode(trim((string) fgets($c)));
                $say('334 UGFzc3dvcmQ6');
                $p = base64_decode(trim((string) fgets($c)));
                $say($u === 'tester' && $p === 'sink-password' ? '235 ok' : '535 denied');
            } elseif ($cmd === 'DATA') {
                $say('354 go');
                $data = '';
                while (($l = fgets($c)) !== false && rtrim($l) !== '.') {
                    $data .= $l;
                }
                $count++;
                file_put_contents("/tmp/mail/$count.tmp", $data);
                rename("/tmp/mail/$count.tmp", "/tmp/mail/$count.eml");
                $say('250 stored');
            } elseif ($cmd === 'QUIT') {
                $say('221 bye');
                break;
            } else {
                $say('250 ok');
            }
        }
        fclose($c);
    }
}
