<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Queue\JobInterface;
use App\Mail\Mailer;
use App\Repositories\ProposalRepository;
use App\Repositories\UserRepository;

/**
 * Job to send proposal status changed notification email.
 */
final class SendProposalStatusChangedNotificationJob implements JobInterface
{
    public function __construct(
        private int $proposalId,
        private string $oldStatus,
        private string $newStatus
    ) {
    }

    public function handle(): void
    {
        $app = \App\Bootstrap\App::getInstance();
        $db = $app->getDatabase();
        $config = $app->getConfig();
        $mailer = new Mailer($config);
        $proposalRepo = new ProposalRepository($db);
        $userRepo = new UserRepository($db);

        $proposal = $proposalRepo->findById($this->proposalId);
        if (!$proposal) {
            error_log("Proposal not found: {$this->proposalId}");
            return;
        }

        // Get proposal speaker
        $speaker = $userRepo->findById($proposal->user_id);
        if (!$speaker) {
            error_log("Proposal has no speaker to notify about status change - proposal_id: " . $this->proposalId);
            return;
        }

        $subject = "Proposal Status Updated: {$proposal->title}";
        $body = $this->renderTemplate('proposal-status-changed', [
            'proposal' => $proposal,
            'speaker' => $speaker,
            'oldStatus' => $this->oldStatus,
            'newStatus' => $this->newStatus,
        ]);

        try {
            $mailer->send(
                $speaker->email,
                $subject,
                $body,
                $config->get('mail.from_name'),
                $config->get('mail.from_address')
            );
            
            error_log('Proposal status changed notification sent - proposal_id: ' . $this->proposalId . ', old_status: ' . $this->oldStatus . ', new_status: ' . $this->newStatus . ', speaker_email: ' . $speaker->email);
        } catch (\Exception $e) {
            error_log('Failed to send proposal status changed notification - proposal_id: ' . $this->proposalId . ', error: ' . $e->getMessage());
        }
    }

    private function renderTemplate(string $template, array $data): string
    {
        $templatePath = dirname(__DIR__, 2) . '/resources/views/emails/' . $template . '.php';
        
        if (!file_exists($templatePath)) {
            return $this->renderSimpleText($template, $data);
        }

        ob_start();
        extract($data);
        include $templatePath;
        return ob_get_clean();
    }

    private function renderSimpleText(string $template, array $data): string
    {
        // Fallback only - templates should exist in resources/views/emails/
        error_log("Email template '{$template}' not found, using fallback");
        return '<html><body><h2>Email Template Missing</h2><p>Template file not found.</p></body></html>';
    }
}
