<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proposal Status Updated</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2c3e50; border-bottom: 2px solid #3498db; padding-bottom: 10px;">Proposal Status Updated</h2>
    
    <p>Your proposal "<strong><?= htmlspecialchars($proposal->title) ?></strong>" status has been updated.</p>
    
    <div style="background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;">
        <p style="margin: 5px 0;"><strong>Previous Status:</strong> 
            <span style="padding: 3px 8px; border-radius: 3px; background-color: #95a5a6; color: white;">
                <?= htmlspecialchars(ucfirst($oldStatus)) ?>
            </span>
        </p>
        <p style="margin: 5px 0;"><strong>New Status:</strong> 
            <span style="padding: 3px 8px; border-radius: 3px; background-color: 
                <?= $newStatus === 'approved' ? '#27ae60' : ($newStatus === 'rejected' ? '#e74c3c' : '#f39c12') ?>; 
                color: white;">
                <?= htmlspecialchars(ucfirst($newStatus)) ?>
            </span>
        </p>
    </div>
    
    <hr style="border: none; border-top: 1px solid #ddd; margin: 30px 0;">
    
    <p style="color: #7f8c8d; font-size: 12px;">
        This is an automated notification. Please do not reply to this email.
    </p>
</body>
</html>
