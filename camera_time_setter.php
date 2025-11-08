<?php

class SAFCameraTimeSetter
{
    private $ip;
    private $port;
    private $username;
    private $password;
    private $sessionId = null;
    
    public function __construct($ip, $port = 34589, $username = 'admin', $password = '')
    {
        $this->ip = $ip;
        $this->port = $port;
        $this->username = $username;
        $this->password = $password;
    }
    
    private function createPacket($json, $commandType = 0x00, $isRequest = true, $field2 = null, $field3 = null)
    {
        $jsonStr = json_encode($json, JSON_UNESCAPED_SLASHES);
        $jsonStr = str_replace(['":', ',"'], ['" : ', ', "'], $jsonStr);
        $jsonStr = str_replace(['{', '}'], ['{ ', ' }'], $jsonStr);
        $jsonLength = strlen($jsonStr);
        
        if ($isRequest) {
            if ($commandType == 0x0e) {
                if ($field2 === null) $field2 = 0x00000001;
                if ($field3 === null) $field3 = 0x06360000;
                $header = pack('V*', 
                    0x000000ff,
                    $commandType,
                    $field2,
                    $field3,
                    $jsonLength
                );
            } else {
                $header = pack('V*', 
                    0x000000ff,
                    0x00000000,
                    0x00000000,
                    0x03e80000,
                    $jsonLength
                );
            }
        } else {
            $header = pack('V*', 
                0x000001ff,
                $commandType,
                0x00000002,
                0x04130000,
                $jsonLength
            );
        }
        
        return $header . $jsonStr . "\n";
    }
    
    private function sendRequest($socket, $packet, $timeout = 5)
    {
        if (!$socket) {
            $socket = @fsockopen($this->ip, $this->port, $errno, $errstr, 5);
            if (!$socket) {
                echo "❌ Connection error: {$errstr} ({$errno})\n";
                return [false, null];
            }
            stream_set_timeout($socket, $timeout);
            stream_set_blocking($socket, true);
        }
        
        fwrite($socket, $packet);
        
        stream_set_blocking($socket, true);
        stream_set_timeout($socket, 5);
        
        $response = '';
        $startTime = microtime(true);
        while (microtime(true) - $startTime < 5) {
            $data = @fread($socket, 4096);
            if ($data !== false && strlen($data) > 0) {
                $response .= $data;
            }
            
            if (strlen($response) >= 20) {
                $meta = stream_get_meta_data($socket);
                if ($meta['eof'] || $meta['timed_out']) {
                    break;
                }
                $jsonLen = unpack('V', substr($response, 16, 4))[1];
                if (strlen($response) >= 20 + $jsonLen) {
                    break;
                }
            }
            
            usleep(50000);
        }
        
        return [$response, $socket];
    }
    
    private function parseResponse($response)
    {
        if (strlen($response) < 20) {
            return null;
        }
        
        $jsonStart = 20;
        $jsonLength = unpack('V', substr($response, 16, 4))[1];
        
        if ($jsonLength > 0 && $jsonLength < 10000 && strlen($response) >= 20 + $jsonLength) {
            $jsonStr = substr($response, $jsonStart, $jsonLength);
            $jsonStr = trim($jsonStr);
            $jsonStr = preg_replace('/[\x00-\x1F\x7F]/', '', $jsonStr);
            $json = json_decode($jsonStr, true);
            return $json;
        }
        
        return null;
    }
    
    public function login($socket = null, $encryptType = 'None')
    {
        echo "Authenticating...\n";
        
        $password = $this->password;
        if ($encryptType === 'MD5' && !empty($password)) {
            $password = md5($password);
        }
        
        $loginJson = [
            'EncryptType' => $encryptType,
            'LoginType' => 'DVRIP-Web',
            'PassWord' => $password,
            'UserName' => $this->username
        ];
        
        $packet = $this->createPacket($loginJson, 0x00);
        list($response, $socket) = $this->sendRequest($socket, $packet);
        
        if (empty($response)) {
            echo "❌ No response to authentication\n";
            if ($socket) fclose($socket);
            return [false, null];
        }
        
        $json = $this->parseResponse($response);
        if ($json && isset($json['Ret']) && $json['Ret'] == 100 && isset($json['SessionID'])) {
            $this->sessionId = $json['SessionID'];
            echo "✅ Authentication successful! SessionID: {$this->sessionId}\n";
            return [true, $socket];
        }
        
        echo "❌ Authentication error\n";
        if ($json) {
            print_r($json);
        }
        if ($socket) fclose($socket);
        return [false, null];
    }
    
    public function setTime($timezone = 'Europe/Moscow', $encryptType = 'None', $socket = null)
    {
        if (!$this->sessionId) {
            list($success, $socket) = $this->login($socket, $encryptType);
            if (!$success) {
                return false;
            }
        }
        
        if (!$socket) {
            echo "❌ No active connection\n";
            return false;
        }
        
        date_default_timezone_set($timezone);
        $now = new DateTime();
        $timeStr = $now->format('Y-m-d H:i:s');
        
        echo "Setting time: {$timeStr}\n";
        
        $sessionIdShort = $this->sessionId;
        if (preg_match('/0x([0-9a-fA-F]+)/', $this->sessionId, $matches)) {
            $sessionIdNum = hexdec($matches[1]);
            $sessionIdShort = '0x' . dechex($sessionIdNum);
        }
        
        // Request 1: OPTimeSettingNoRTC
        echo "Sending OPTimeSettingNoRTC...\n";
        $timeJson1 = [
            'Name' => 'OPTimeSettingNoRTC',
            'OPTimeSettingNoRTC' => $timeStr,
            'SessionID' => $sessionIdShort
        ];
        
        $packet1 = $this->createPacket($timeJson1, 0x0e, true, 0x00000001, 0x06360000);
        list($response1, $socket) = $this->sendRequest($socket, $packet1);
        
        if (empty($response1)) {
            echo "❌ No response to OPTimeSettingNoRTC\n";
            if ($socket && is_resource($socket)) {
                fclose($socket);
            }
            return false;
        }
        
        $json1 = $this->parseResponse($response1);
        if ($json1 && isset($json1['Ret']) && $json1['Ret'] == 100) {
            echo "✅ OPTimeSettingNoRTC successful (Ret = 100)\n";
        } else {
            echo "⚠️  OPTimeSettingNoRTC: Ret = " . ($json1['Ret'] ?? 'unknown') . "\n";
        }
        
        // Small delay between requests
        usleep(500000);
        
        // Request 2: OPTimeSetting (for RTC)
        echo "Sending OPTimeSetting (RTC)...\n";
        $timeJson2 = [
            'Name' => 'OPTimeSetting',
            'OPTimeSetting' => $timeStr,
            'SessionID' => $sessionIdShort
        ];
        
        $packet2 = $this->createPacket($timeJson2, 0x0e, true, 0x00000006, 0x05aa0000);
        list($response2, $socket) = $this->sendRequest($socket, $packet2);
        
        if (empty($response2)) {
            echo "❌ No response to OPTimeSetting\n";
            if ($socket && is_resource($socket)) {
                fclose($socket);
            }
            return false;
        }
        
        $json2 = $this->parseResponse($response2);
        if ($json2 && isset($json2['Ret'])) {
            if ($json2['Ret'] == 100) {
                echo "✅✅✅ TIME SUCCESSFULLY SET ON RTC! ✅✅✅\n";
                
                // Check time immediately after setting
                echo "\nChecking set time...\n";
                sleep(1);
                
                if ($socket && is_resource($socket)) {
                    $timeQueryJson = [
                        'Name' => 'OPTimeQuery',
                        'SessionID' => $sessionIdShort
                    ];
                    
                    $queryPacket = $this->createPacket($timeQueryJson, 0x0e, true, 0x00000001, 0x06360000);
                    list($queryResponse, $socket) = $this->sendRequest($socket, $queryPacket);
                    
                    if (!empty($queryResponse)) {
                        $queryJson = $this->parseResponse($queryResponse);
                        if ($queryJson && isset($queryJson['OPTimeQuery'])) {
                            echo "✅ Current time on DVR: {$queryJson['OPTimeQuery']}\n";
                            echo "Expected: {$timeStr}\n";
                            if ($queryJson['OPTimeQuery'] == $timeStr) {
                                echo "✅✅✅ TIME MATCHES! ✅✅✅\n";
                            } else {
                                echo "⚠️  Time does not match - RTC battery may be dead\n";
                                echo "⚠️  Or DVR does not save time without battery\n";
                            }
                        }
                    }
                }
                
                if ($socket && is_resource($socket)) {
                    fclose($socket);
                }
                
                return true;
            } else {
                echo "❌ OPTimeSetting error: Ret = {$json2['Ret']}\n";
                return false;
            }
        }
        
        echo "❌ Failed to parse OPTimeSetting response\n";
        return false;
    }
    
    public function getTime($encryptType = 'None', $socket = null)
    {
        if (!$this->sessionId) {
            list($success, $socket) = $this->login($socket, $encryptType);
            if (!$success) {
                return false;
            }
        }
        
        if (!$socket) {
            echo "❌ No active connection\n";
            return false;
        }
        
        $sessionIdShort = $this->sessionId;
        if (preg_match('/0x([0-9a-fA-F]+)/', $this->sessionId, $matches)) {
            $sessionIdNum = hexdec($matches[1]);
            $sessionIdShort = '0x' . dechex($sessionIdNum);
        }
        
        echo "\nRequesting current time on DVR...\n";
        
        $timeJson = [
            'Name' => 'OPTimeQuery',
            'SessionID' => $sessionIdShort
        ];
        
        $packet = $this->createPacket($timeJson, 0x0e, true, 0x00000001, 0x06360000);
        list($response, $socket) = $this->sendRequest($socket, $packet);
        
        if ($socket && is_resource($socket)) {
            fclose($socket);
        }
        
        if (empty($response)) {
            echo "❌ No response to time query\n";
            return false;
        }
        
        $json = $this->parseResponse($response);
        if ($json && isset($json['OPTimeQuery'])) {
            echo "✅ Current time on DVR: {$json['OPTimeQuery']}\n";
            return $json['OPTimeQuery'];
        }
        
        echo "❌ Failed to get time\n";
        if ($json) {
            print_r($json);
        }
        return false;
    }
}

$camera = new SAFCameraTimeSetter('192.168.60.162', 34589, 'admin', '');
$result = $camera->setTime('Europe/Moscow', 'None');

if ($result) {
    echo "\nChecking set time...\n";
    sleep(2);
    $camera2 = new SAFCameraTimeSetter('192.168.60.162', 34589, 'admin', '');
    $camera2->getTime('None');
}
