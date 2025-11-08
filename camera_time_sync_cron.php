<?php
/**
 * Script for time synchronization on SAF-04CH04A DVR
 * Usage in cron: every 5 minutes
 * Example: 0,5,10,15,20,25,30,35,40,45,50,55 * * * * /usr/bin/php /home/dmitry/.develop/php/My/Home/Video/camera_time_sync_cron.php
 */

require_once __DIR__ . '/camera_time_setter.php';

$camera = new SAFCameraTimeSetter('192.168.60.162', 34589, 'admin', '');
$result = $camera->setTime('Europe/Moscow', 'None');

if ($result) {
    echo date('Y-m-d H:i:s') . " - Time successfully set\n";
    exit(0);
} else {
    echo date('Y-m-d H:i:s') . " - Time setting error\n";
    exit(1);
}
