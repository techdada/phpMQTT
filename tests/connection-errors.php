<?php
namespace techdada {
    // Deterministic failure cases without a real broker or certificate fixtures.
    $scenario = 'zero';
    $sslErrors = array();
    $socketCalls = 0;
    function stream_get_transports() {
        global $scenario;
        return $scenario === 'no-tls' ? array('tcp') : array('tcp','tls');
    }
    function openssl_error_string() {
        global $sslErrors;
        return $sslErrors ? array_shift($sslErrors) : false;
    }
    function stream_socket_client($uri, &$errno, &$errstr, $timeout, $flags, $context) {
        global $scenario, $sslErrors, $socketCalls;
        $socketCalls++;
        $errno = 0; $errstr = '';
        if ($scenario === 'exception') throw new \RuntimeException('Socket setup exception');
        if ($scenario === 'zero') {
            // Generate real E_WARNINGs, but never attempt a network connection.
            \stream_socket_client('unavailable-diagnostic-transport://127.0.0.1:1', $unusedCode, $unusedText);
            $sslErrors[] = 'OpenSSL: certificate verify failed';
        } elseif ($scenario === 'refused') {
            $errno = 111; $errstr = 'Connection refused';
        }
        return false;
    }
}
namespace {
    if (!function_exists('openssl_error_string')) {
        function openssl_error_string() { return \techdada\openssl_error_string(); }
    }
    require __DIR__.'/../phpMQTT.php';
    function diagnosticCheck($ok, $message) { if (!$ok) throw new RuntimeException($message); }
    $previousWarnings = array();
    $previous = function ($severity, $message) use (&$previousWarnings) { $previousWarnings[] = $message; return true; };
    set_error_handler($previous);
    try {
        $client = new techdada\phpMQTT('broker.example.invalid',8883,'diagnostics');
        $client->lastError = 'old error';
        diagnosticCheck(!$client->connect(true,null,'user','private-password'), 'Unexpected connection');
        diagnosticCheck(strpos($client->lastError,'errno 0') !== false
            && strpos($client->lastError,'unavailable-diagnostic-transport') !== false
            && strpos($client->lastError,'certificate verify failed') !== false, 'errno=0 lost stream/OpenSSL details');
        diagnosticCheck(strpos($client->lastError,'tls://broker.example.invalid:8883') !== false, 'Missing destination/transport');
        diagnosticCheck(strpos($client->lastError,'private-password') === false && !$previousWarnings, 'Credentials/warnings escaped diagnostics');
        $current = set_error_handler($previous); restore_error_handler();
        diagnosticCheck($current === $previous, 'Previous error handler not restored');
        $scenario = 'empty';
        $sslErrors = array('stale OpenSSL error');
        diagnosticCheck(!$client->connect() && strpos($client->lastError,'without further PHP diagnostics') !== false
            && strpos($client->lastError,'stale') === false, 'Fallback missing or stale error leaked');
        $scenario = 'exception';
        diagnosticCheck(!$client->connect() && strpos($client->lastError,'Socket setup exception') !== false, 'Setup exception lost');
        $current = set_error_handler($previous); restore_error_handler();
        diagnosticCheck($current === $previous, 'Exception leaked error handler');
        $scenario = 'no-tls'; $calls = $socketCalls;
        diagnosticCheck(!$client->connect() && strpos($client->lastError,'PHP OpenSSL extension') !== false
            && $socketCalls === $calls, 'Missing TLS support not detected early');
        $scenario = 'empty'; $client->cafile = __DIR__.'/intentionally-missing-ca.pem';
        diagnosticCheck(!$client->connect() && strpos($client->lastError,'CA file is missing or not readable') !== false
            && $socketCalls === $calls, 'Unreadable CA file not detected early');
        $scenario = 'refused';
        $client = new techdada\phpMQTT('127.0.0.1',1883,'diagnostics',null,false);
        diagnosticCheck(!$client->connect() && strpos($client->lastError,'errno 111') !== false
            && strpos($client->lastError,'Connection refused') !== false, 'System error details lost');
        echo "PASS connection warnings, errno=0, OpenSSL diagnostics, prerequisites and handler restoration\n";
    } finally { restore_error_handler(); }
}
