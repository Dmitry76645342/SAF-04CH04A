# SAF-04CH04A DVR Time Synchronization

A PHP script for automatically setting time on the old Chinese DVR (Digital Video Recorder) model **SAF-04CH04A** using the DVRIP-Web protocol.

## Problem

The SAF-04CH04A DVR constantly resets its time, likely due to a dead RTC (Real-Time Clock) battery. The device is approximately 20 years old and doesn't maintain time after power loss.

## Solution

This project reverse-engineered the DVRIP-Web protocol used by the CMS2.0 Windows application to communicate with the DVR. By analyzing network traffic dumps captured during time setting operations, we were able to:

1. Identify the authentication mechanism
2. Decode the binary packet format
3. Implement time setting commands in PHP

## Protocol Details

The DVR uses a custom protocol called **DVRIP-Web** on port **34589**:

- **Authentication**: `EncryptType = "None"` with empty password for old DVRs
- **Packet Format**: 20-byte binary header + JSON payload
- **Time Setting**: Requires two commands:
  - `OPTimeSettingNoRTC` - Temporary time setting
  - `OPTimeSetting` - RTC time setting (persistent)

### Packet Header Structure

```
Offset  Size  Description
0x00    4     Magic number (0x000000FF)
0x04    4     Command type (0x0E for time commands)
0x08    4     Field 2 (0x01 for NoRTC, 0x06 for RTC)
0x0C    4     Field 3 (0x06360000 for NoRTC, 0x05AA0000 for RTC)
0x10    4     JSON payload length (little-endian)
0x14    N     JSON payload + newline
```

## Installation

1. Clone this repository:
```bash
git clone <repository-url>
cd Video
```

2. Ensure PHP is installed (PHP 7.0+):
```bash
php --version
```

3. Update the IP address in the scripts if needed (default: `192.168.60.162`)

## Usage

### Manual Time Setting

Run the script directly:

```bash
php camera_time_setter.php
```

This will:
- Authenticate with the DVR
- Set current time using both `OPTimeSettingNoRTC` and `OPTimeSetting` commands
- Verify the time was set correctly

### Automatic Time Synchronization (Cron)

For continuous time synchronization, set up a cron job:

```bash
crontab -e
```

Add the following line to run every 5 minutes:

```
0,5,10,15,20,25,30,35,40,45,50,55 * * * * /usr/bin/php /path/to/camera_time_sync_cron.php
```

Or use the simpler syntax (if supported):

```
*/5 * * * * /usr/bin/php /path/to/camera_time_sync_cron.php
```

## Configuration

Edit the scripts to change:

- **IP Address**: Default `192.168.60.162`
- **Port**: Default `34589`
- **Username**: Default `admin`
- **Password**: Default empty (for old DVRs)
- **Timezone**: Default `Europe/Moscow`

## Files

- `camera_time_setter.php` - Main script with SAFCameraTimeSetter class
- `camera_time_sync_cron.php` - Cron-friendly version for automatic synchronization

## How It Works

1. **Authentication**: Connects to the DVR and authenticates using `EncryptType = "None"` with empty password
2. **Session Management**: Receives a SessionID that's used for subsequent commands
3. **Time Setting**: Sends two commands:
   - `OPTimeSettingNoRTC` with Field 2 = 0x01, Field 3 = 0x06360000
   - `OPTimeSetting` with Field 2 = 0x06, Field 3 = 0x05AA0000
4. **Verification**: Optionally queries the current time to verify it was set correctly

## Reverse Engineering Process

The protocol was reverse-engineered by:

1. Capturing network traffic using Wireshark while setting time via CMS2.0 application
2. Analyzing TCP streams to identify the DVRIP-Web protocol
3. Extracting binary packet headers and JSON payloads
4. Testing different authentication methods (MD5 vs None)
5. Identifying the correct field values for time setting commands

Key findings:
- Old DVRs require `EncryptType = "None"` instead of `"MD5"`
- Time setting requires two separate commands for proper RTC synchronization
- The protocol uses a single TCP connection for the entire session

## Troubleshooting

### Time doesn't persist

If time is set successfully (Ret = 100) but doesn't persist:
- The RTC battery is likely dead
- Use cron to periodically sync time (every 5 minutes recommended)
- Consider replacing the RTC battery if possible

### Connection errors

- Verify the DVR is accessible: `ping 192.168.60.162`
- Check port 34589 is open: `nc -zv 192.168.60.162 34589`
- Ensure firewall allows connections

### Authentication fails

- Try `EncryptType = "None"` (for old DVRs)
- Try `EncryptType = "MD5"` (for newer DVRs)
- Verify username and password are correct

## Technical Details

- **Protocol**: DVRIP-Web (custom binary + JSON)
- **Port**: 34589 (TCP)
- **Authentication**: None/MD5
- **Session**: Single TCP connection per operation
- **Response Codes**: Ret = 100 means success

## License

This project is provided as-is for educational and practical purposes.

## Acknowledgments

This project was made possible by analyzing network traffic dumps from the CMS2.0 Windows application. The DVRIP-Web protocol documentation is not publicly available, so reverse engineering was necessary.

## Contributing

If you have improvements or find issues, please open an issue or submit a pull request.


