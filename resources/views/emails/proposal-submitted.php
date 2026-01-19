<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Proposal Submitted</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2c3e50; border-bottom: 2px solid #3498db; padding-bottom: 10px;">New Proposal Submitted</h2>
    
    <p>A new proposal has been submitted for review.</p>
    
    <div style="background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;">
        <p style="margin: 5px 0;"><strong>Title:</strong> <?= htmlspecialchars($proposal->title) ?></p>
        <p style="margin: 5px 0;"><strong>Author:</strong> <?= htmlspecialchars($author) ?></p>
        <p style="margin: 5px 0;"><strong>Submitted:</strong> <?= htmlspecialchars($proposal->created_at) ?></p>
    </div>
    
    <?php if ($proposal->description): ?>
        <div style="margin: 20px 0;">
            <p><strong>Description:</strong></p>
            <p style="background-color: #ffffff; padding: 15px; border-left: 4px solid #3498db; white-space: pre-wrap;"><?= htmlspecialchars($proposal->description) ?></p>
        </div>
    <?php endif; ?>
    
    <hr style="border: none; border-top: 1px solid #ddd; margin: 30px 0;">
    
    <p style="color: #7f8c8d; font-size: 12px;">
        This is an automated notification. Please review the proposal in the admin panel.
    </p>
</body>
</html>
