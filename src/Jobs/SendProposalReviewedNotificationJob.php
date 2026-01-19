<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Bootstrap\App;
use App\Queue\JobInterface;
use App\Mail\Mailer;
use App\Models\Review;
use App\Repositories\ProposalRepository;
use App\Repositories\ReviewRepository;
use App\Repositories\UserRepository;

/**
 * Job to send proposal reviewed notification email.
 */
final class SendProposalReviewedNotificationJob implements JobInterface
{
    public function __construct(
        private int $proposalId,
        private int $reviewId
    ) {
    }

    public function handle(): void
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $config = $app->getConfig();
        $mailer = new Mailer($config);
        $proposalRepo = new ProposalRepository($db);
        $reviewRepo = new ReviewRepository($db);
        $userRepo = new UserRepository($db);

        $proposal = $proposalRepo->findById($this->proposalId);
        $review = $reviewRepo->findById($this->reviewId);
        
        if (!$proposal || !$review) {
            error_log("Proposal or review not found: proposal={$this->proposalId}, review={$this->reviewId}");
            return;
        }

        // Get proposal speaker
        $speaker = $userRepo->findById($proposal->user_id);
        if (!$speaker) {
            error_log("Proposal has no speaker to notify about review - proposal_id: " . $this->proposalId);
            return;
        }

        // Get reviewer
        $reviewer = $userRepo->findById($review->reviewer_id);
        $reviewerName = $reviewer ? $reviewer->name : 'Unknown';

        $subject = "Your Proposal Has Been Reviewed";
        $body = $this->renderTemplate('proposal-reviewed', [
            'proposal' => $proposal,
            'review' => $review,
            'speaker' => $speaker,
            'reviewer' => $reviewerName,
        ]);

        try {
            $mailer->send(
                $speaker->email,
                $subject,
                $body,
                $config->get('mail.from_name'),
                $config->get('mail.from_address')
            );
            
            error_log('Proposal reviewed notification sent - proposal_id: ' . $this->proposalId . ', review_id: ' . $this->reviewId . ', speaker_email: ' . $speaker->email);
        } catch (\Exception $e) {
            error_log('Failed to send proposal reviewed notification - proposal_id: ' . $this->proposalId . ', review_id: ' . $this->reviewId . ', error: ' . $e->getMessage());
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
