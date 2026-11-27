<?php

namespace App\Console\Commands;

use App\Services\Firewall\WebAppSecurityAuditService;
use Illuminate\Console\Command;

class RunFirewallSecurityAudit extends Command
{
    protected $signature = 'firewall:security-audit {--notify : Send summary card to IT S-Chat when critical/high findings exist}';

    protected $description = 'Run read-only Web App + FortiGate Security Audit and optionally alert IT S-Chat';

    public function handle(WebAppSecurityAuditService $service): int
    {
        $notify = (bool) $this->option('notify') || (bool) config('fortigate.audit.notify_chat', true);

        $run = $service->runFullSelfScan(
            userId: null,
            channel: 'scheduler',
            notify: $notify,
        );

        $summary = is_array($run->summary) ? $run->summary : [];
        $this->info(sprintf(
            'Security Audit Run #%d completed: total=%d | critical=%d | high=%d | medium=%d | needs_validation=%d',
            $run->id,
            (int) ($summary['total'] ?? 0),
            (int) ($summary['critical'] ?? 0),
            (int) ($summary['high'] ?? 0),
            (int) ($summary['medium'] ?? 0),
            (int) ($summary['needs_validation'] ?? 0),
        ));

        return self::SUCCESS;
    }
}
