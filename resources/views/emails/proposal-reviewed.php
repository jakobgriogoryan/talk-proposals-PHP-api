<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Proposal Has Been Reviewed</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2c3e50; border-bottom: 2px solid #3498db; padding-bottom: 10px;">Your Proposal Has Been Reviewed</h2>
    
    <p>Your proposal "<strong><?= htmlspecialchars($proposal->title) ?></strong>" has been reviewed.</p>
    
    <div style="background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;">
        <p style="margin: 5px 0;"><strong>Rating:</strong> <?= htmlspecialchars((string)$review->rating) ?>/<?= $review->rating === 10 ? '10' : '5' ?></p>
        <p style="margin: 5px 0;"><strong>Reviewer:</strong> <?= htmlspecialchars($reviewer) ?></p>
    </div>
    
    <?php if ($review->comment): ?>
        <div style="margin: 20px 0;">
            <p><strong>Comment:</strong></p>
            <p style="background-color: #ffffff; padding: 15px; border-left: 4px solid #3498db; white-space: pre-wrap;"><?= htmlspecialchars($review->comment) ?></p>
        </div>
    <?php else: ?>
        <p style="color: #7f8c8d; font-style: italic;">No comment provided.</p>
    <?php endif; ?>
    
    <hr style="border: none; border-top: 1px solid #ddd; margin: 30px 0;">
    
    <p style="color: #7f8c8d; font-size: 12px;">
        This is an automated notification. Please do not reply to this email.
    </p>
</body>
</html>
