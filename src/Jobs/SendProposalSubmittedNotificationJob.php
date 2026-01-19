<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Queue\JobInterface;
use App\Mail\Mailer;
use App\Models\Proposal;
use App\Repositories\UserRepository;

/**
 * Job to send proposal submitted notification email.
 */
final class SendProposalSubmittedNotificationJob implements JobInterface
{
    public function __construct(
        private int $proposalId
    ) {
    }

    public function handle(): void
    {
        $app = \App\Bootstrap\App::getInstance();
        $db = $app->getDatabase();
        $config = $app->getConfig();
        $mailer = new Mailer($config);
        $userRepo = new UserRepository($db);
        $proposalRepo = new \App\Repositories\ProposalRepository($db);

        $proposal = $proposalRepo->findById($this->proposalId);
        if (!$proposal) {
            error_log("Proposal not found: {$this->proposalId}");
            return;
        }

        // Get all admin users
        $admins = $userRepo->findByRole('admin');
        
        if (empty($admins)) {
            error_log('No admin users found to notify about proposal submission - proposal_id: ' . $this->proposalId);
            return;
        }

        // Get proposal author
        $author = $userRepo->findById($proposal->user_id);
        $authorName = $author ? $author->name : 'Unknown';

        foreach ($admins as $admin) {
            $subject = "New Proposal Submitted: {$proposal->title}";
            $body = $this->renderTemplate('proposal-submitted', [
                'proposal' => $proposal,
                'author' => $authorName,
                'admin' => $admin,
            ]);

            try {
                $mailer->send(
                    $admin->email,
                    $subject,
                    $body,
                    $config->get('mail.from_name'),
                    $config->get('mail.from_address')
                );
            } catch (\Exception $e) {
                error_log('Failed to send proposal submitted notification - proposal_id: ' . $this->proposalId . ', admin_email: ' . $admin->email . ', error: ' . $e->getMessage());
            }
        }

        error_log('Proposal submitted notifications sent - proposal_id: ' . $this->proposalId . ', admin_count: ' . count($admins));
    }

    private function renderTemplate(string $template, array $data): string
    {
        $templatePath = dirname(__DIR__, 2) . '/resources/views/emails/' . $template . '.php';
        
        if (!file_exists($templatePath)) {
            // Fallback to simple text email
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
