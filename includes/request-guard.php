<?php
/**
 * Lightweight request-wide abuse protection.
 *
 * This file is loaded by config.php before page output. It uses APCu when it is
 * available and an atomic file-counter fallback otherwise, so it does not add a
 * database query to every page request.
 */

if (PHP_SAPI === 'cli' || !defined('RATE_LIMIT_ENABLED') || !RATE_LIMIT_ENABLED) {
    return;
}

function request_guard_client_ip(): string
{
    // Do not trust X-Forwarded-For here: it can be supplied by a client unless
    // the web server has been explicitly configured to overwrite it.
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
}

function request_guard_increment(string $bucket, int $windowSeconds): int
{
    $window = intdiv(time(), $windowSeconds);
    $key = 'mobileshop:rate-limit:' . $bucket . ':' . $window;

    if (function_exists('apcu_inc')) {
        $success = false;
        $count = apcu_inc($key, 1, $success, $windowSeconds + 1);
        if ($success) {
            return (int) $count;
        }

        apcu_add($key, 1, $windowSeconds + 1);
        return 1;
    }

    $directory = ROOT_PATH . '/cache/rate-limit';
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        // Preserve availability if the server cannot create its cache directory.
        return 1;
    }

    $file = $directory . '/' . hash('sha256', $key) . '.json';
    $handle = @fopen($file, 'c+');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        return 1;
    }

    $data = stream_get_contents($handle);
    $record = $data !== false ? json_decode($data, true) : null;
    $count = is_array($record) && ($record['window'] ?? null) === $window
        ? (int) ($record['count'] ?? 0) + 1
        : 1;

    rewind($handle);
    ftruncate($handle, 0);
    fwrite($handle, json_encode(['window' => $window, 'count' => $count]));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    // Probabilistic cleanup keeps stale fallback counters from accumulating.
    if (random_int(1, 250) === 1) {
        foreach (glob($directory . '/*.json') ?: [] as $candidate) {
            if (@filemtime($candidate) < time() - ($windowSeconds * 3)) {
                @unlink($candidate);
            }
        }
    }

    return $count;
}

function request_guard_reject(int $retryAfter): never
{
    if (!headers_sent()) {
        http_response_code(429);
        header('Retry-After: ' . max(1, $retryAfter));
        header('Cache-Control: no-store');
        header('X-RateLimit-Policy: request-limit');
    }

    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $isJson = str_contains($accept, 'application/json')
        || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || str_contains($uri, '/actions/');

    if ($isJson) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['status' => false, 'message' => 'Too many requests. Please try again shortly.']);
    } else {
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Too many requests. Please try again shortly.';
    }
    exit;
}

$windowSeconds = max(1, (int) RATE_LIMIT_WINDOW_SECONDS);
$retryAfter = $windowSeconds - (time() % $windowSeconds);
$ipHash = hash('sha256', request_guard_client_ip());

if (request_guard_increment('all:' . $ipHash, $windowSeconds) > RATE_LIMIT_REQUESTS_PER_WINDOW) {
    request_guard_reject($retryAfter);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
    && request_guard_increment('write:' . $ipHash, $windowSeconds) > RATE_LIMIT_WRITE_REQUESTS_PER_WINDOW) {
    request_guard_reject($retryAfter);
}
