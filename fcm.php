<?php
// fcm.php - Firebase Cloud Messaging Helper

/**
 * Send FCM Push Notification
 * 
 * @param string $token Device FCM token
 * @param string $title Notification title
 * @param string $body Notification body
 * @param array $data Additional data payload
 * @return array Response from FCM
 */
function sendFCMNotification($token, $title, $body, $data = []) {
    // Your Firebase Server Key
    // Get it from: Firebase Console > Project Settings > Cloud Messaging > Server Key
    $serverKey = '870943341752';
    
    $url = 'https://fcm.googleapis.com/fcm/send';
    
    $notification = [
        'title' => $title,
        'body' => $body,
        'sound' => 'default',
        'badge' => '1',
        'icon' => 'ic_notification',
        'color' => '#0077B5' // LinkedIn blue
    ];
    
    $payload = [
        'to' => $token,
        'notification' => $notification,
        'data' => array_merge($data, [
            'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
            'timestamp' => date('Y-m-d H:i:s')
        ]),
        'priority' => 'high'
    ];
    
    $headers = [
        'Authorization: key=' . $serverKey,
        'Content-Type: application/json'
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    
    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $response = json_decode($result, true);
    
    if ($httpCode == 200 && isset($response['success']) && $response['success'] == 1) {
        error_log("✅ FCM notification sent successfully to: " . substr($token, 0, 20) . "...");
        return ['success' => true, 'response' => $response];
    } else {
        error_log("❌ FCM notification failed: " . $result);
        return ['success' => false, 'error' => $result];
    }
}

/**
 * Send FCM notification to multiple devices
 * 
 * @param array $tokens Array of FCM tokens
 * @param string $title Notification title
 * @param string $body Notification body
 * @param array $data Additional data
 * @return array Results for each token
 */
function sendFCMNotificationToMultiple($tokens, $title, $body, $data = []) {
    $results = [];
    
    foreach ($tokens as $token) {
        $results[] = sendFCMNotification($token, $title, $body, $data);
    }
    
    return $results;
}

/**
 * Send topic-based notification (broadcast)
 * 
 * @param string $topic Topic name
 * @param string $title Notification title
 * @param string $body Notification body
 * @param array $data Additional data
 * @return array Response from FCM
 */
function sendFCMTopicNotification($topic, $title, $body, $data = []) {
    $serverKey = '870943341752';
    
    $url = 'https://fcm.googleapis.com/fcm/send';
    
    $notification = [
        'title' => $title,
        'body' => $body,
        'sound' => 'default',
        'badge' => '1'
    ];
    
    $payload = [
        'to' => '/topics/' . $topic,
        'notification' => $notification,
        'data' => $data,
        'priority' => 'high'
    ];
    
    $headers = [
        'Authorization: key=' . $serverKey,
        'Content-Type: application/json'
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    
    $result = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($result, true);
}
?>