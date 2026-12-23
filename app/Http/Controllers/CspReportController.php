<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class CspReportController extends Controller
{
    public function __invoke(Request $request)
    {
        $body = json_decode($request->getContent(), true);
        $report = $body['csp-report'] ?? ($body[0]['body'] ?? null);

        if (is_array($report)) {
            $directive = (string) ($report['violated-directive'] ?? $report['effectiveDirective'] ?? '');
            $blocked = (string) ($report['blocked-uri'] ?? $report['blockedURL'] ?? '');
            $blockedHost = parse_url($blocked, PHP_URL_HOST) ?: $blocked;
            // Log each distinct (directive, host) once per day to keep the log small.
            $key = 'csp:' . sha1($directive . '|' . $blockedHost);
            if (Cache::add($key, 1, 86400)) {
                Log::channel('security')->info('CSP violation', [
                    'directive' => mb_substr($directive, 0, 100),
                    'blocked' => mb_substr($blockedHost, 0, 200),
                    'page' => mb_substr(strtok((string) ($report['document-uri'] ?? $report['documentURL'] ?? ''), '?'), 0, 200),
                ]);
            }
        }

        return response()->noContent();
    }
}
