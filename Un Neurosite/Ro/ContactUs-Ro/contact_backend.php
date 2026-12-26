<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';

// Email configuration. Configure production addresses with environment variables.
$to_email = getenv('NEUROBOTIX_CONTACT_TO') ?: 'ftc.neurobotix@gmail.com';
$from_email = getenv('NEUROBOTIX_MAIL_FROM') ?: 'noreply@neurobotix.com';
$from_name = 'Neurobotix Contact Form';

// Set headers for JSON response
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

try {
    // Get POST data
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('No data received');
    }
    
    $name = trim($input['name'] ?? '');
    $email = trim($input['email'] ?? '');
    $message = trim($input['message'] ?? '');
    $website = trim($input['website'] ?? '');

    if ($website !== '') {
        // Acceptă silențios trimiterile identificate de câmpul ascuns anti-spam.
        echo json_encode(['success' => true, 'message' => 'Mesaj trimis cu succes.']);
        exit;
    }
    
    // Validate input
    if (empty($name) || empty($email) || empty($message)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Toate câmpurile sunt obligatorii.']);
        exit;
    }
    
    if (strpbrk($email, "\r\n") !== false || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Introdu o adresă de email validă.']);
        exit;
    }
    
    if (strlen($name) > 100 || strlen($email) > 254 || strlen($message) > 5000) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Unul sau mai multe câmpuri sunt prea lungi.']);
        exit;
    }

    // Connect using credentials supplied by the web server environment.
    $pdo = neurobotixPdo();

    // Limit each IP address to three submissions per minute.
    $ipAddress = substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'Unknown'), 0, 45);
    $rateLimit = $pdo->prepare('SELECT COUNT(*) FROM contact_messages WHERE ip_address = ? AND created_at > (NOW() - INTERVAL 1 MINUTE)');
    $rateLimit->execute([$ipAddress]);
    if ((int) $rateLimit->fetchColumn() >= 3) {
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Too many messages. Please try again in a minute.']);
        exit;
    }
    
    // Insert message into database
    $stmt = $pdo->prepare("INSERT INTO contact_messages (name, email, message, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([
        $name,
        $email,
        $message,
        $ipAddress,
        substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'), 0, 1000)
    ]);

    $safeName = neurobotixEscape($name);
    $safeEmail = neurobotixEscape($email);
    $safeMessage = nl2br(neurobotixEscape($message));
    
    // Prepare email content
    $subject = 'New Contact Form Message from ' . str_replace(["\r", "\n"], ' ', $name);
    
    $emailBody = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(135deg, #9370db, #8a2be2); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { background: #f9f9f9; padding: 20px; border-radius: 0 0 10px 10px; }
            .field { margin-bottom: 15px; }
            .label { font-weight: bold; color: #9370db; }
            .value { margin-left: 10px; }
            .footer { text-align: center; margin-top: 20px; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>📧 New Contact Form Message</h2>
                <p>Someone has sent you a message through the Neurobotix website</p>
            </div>
            <div class='content'>
                <div class='field'>
                    <span class='label'>👤 Name:</span>
                    <span class='value'>$safeName</span>
                </div>
                <div class='field'>
                    <span class='label'>📧 Email:</span>
                    <span class='value'>$safeEmail</span>
                </div>
                <div class='field'>
                    <span class='label'>💬 Message:</span>
                    <div class='value' style='margin-top: 10px; background: white; padding: 15px; border-radius: 5px; border-left: 4px solid #9370db;'>$safeMessage</div>
                </div>
                <div class='field'>
                    <span class='label'>🌐 IP Address:</span>
                    <span class='value'>" . neurobotixEscape($ipAddress) . "</span>
                </div>
                <div class='field'>
                    <span class='label'>⏰ Time:</span>
                    <span class='value'>" . date('Y-m-d H:i:s') . "</span>
                </div>
            </div>
            <div class='footer'>
                <p>This message was sent automatically from the Neurobotix contact form</p>
                <p>You can reply directly to: $safeEmail</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    // Email headers
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=UTF-8',
        'From: ' . $from_name . ' <' . $from_email . '>',
        'Reply-To: ' . $email,
        'X-Mailer: PHP/' . phpversion()
    ];
    
    // Send email
    $mailSent = mail($to_email, $subject, $emailBody, implode("\r\n", $headers));
    
    if (!$mailSent) {
        error_log('[Neurobotix contact] Notification email could not be sent for message ID ' . $pdo->lastInsertId());
    }
    
    // Send auto-reply to user
    $userSubject = "Thank you for contacting Neurobotix!";
    $userBody = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(135deg, #9370db, #8a2be2); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
            .content { background: #f9f9f9; padding: 20px; border-radius: 0 0 10px 10px; }
            .footer { text-align: center; margin-top: 20px; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>🤖 Thank you for contacting Neurobotix!</h2>
            </div>
            <div class='content'>
                <p>Dear <strong>$safeName</strong>,</p>
                <p>Thank you for reaching out to us! We have received your message and will get back to you as soon as possible.</p>
                <p><strong>Your message:</strong></p>
                <div style='background: white; padding: 15px; border-radius: 5px; border-left: 4px solid #9370db; margin: 15px 0;'>$safeMessage</div>
                <p>We typically respond within 24-48 hours during business days.</p>
                <p>Best regards,<br><strong>The Neurobotix Team</strong></p>
            </div>
            <div class='footer'>
                <p>This is an automated response. Please do not reply to this email.</p>
                <p>For urgent matters, please contact us directly.</p>
            </div>
        </div>
    </body>
    </html>
    ";
    
    $userHeaders = [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=UTF-8',
        'From: ' . $from_name . ' <' . $from_email . '>',
        'X-Mailer: PHP/' . phpversion()
    ];
    
    if (!mail($email, $userSubject, $userBody, implode("\r\n", $userHeaders))) {
        error_log('[Neurobotix contact] Auto-reply email could not be sent for message ID ' . $pdo->lastInsertId());
    }
    
    // Success response
    echo json_encode([
        'success' => true,
        'message' => 'Message sent successfully! We\'ll get back to you soon.',
        'id' => $pdo->lastInsertId()
    ]);
    
} catch (Throwable $e) {
    neurobotixLog($e);
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'We could not send your message right now. Please try again later.'
    ]);
}
?>
