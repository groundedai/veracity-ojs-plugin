# Veracity OJS Plugin

A plugin for Open Journal Systems (OJS) that integrates with the Veracity API to perform automated citation checking on manuscript submissions.

## Overview

The Veracity plugin automatically processes manuscript files uploaded to OJS and sends them to the Veracity API for citation verification and analysis. This helps ensure academic integrity by checking citations in submitted manuscripts.

## Requirements

- OJS 3.5+
- PHP 8.2 or higher with cURL extension
- Valid Veracity API key
- Supported manuscript formats: PDF, DOC, DOCX, TXT, RTF, ODT

## Installation

1. Download or clone this plugin into your OJS `plugins/generic/` directory:
   ```bash
   cd plugins/generic/
   git clone https://github.com/groundedai/veracity-ojs-plugin.git veracity-ojs-plugin
   cp -r veracity-ojs-plugin/plugin veracity
   ```

2. Log in to OJS as an administrator or journal manager

3. Navigate to **Settings > Website > Plugins**

4. Find "Veracity" in the plugin list and click **Enable**

## Configuration

1. After enabling the plugin, click the **Settings** button next to the Veracity plugin

2. Enter your Veracity API key in the provided field

3. Click **Save**

To obtain an API key, contact: **support@groundedai.company**

## How It Works

### Workflow

1. **Author Submission**: Author uploads a manuscript file during submission
2. **Automatic Detection**: Plugin detects manuscript files (file stage 2)
3. **API Submission**: File is automatically sent to Veracity API
4. **ID Mapping**: Plugin stores Veracity transaction and file IDs for tracking
5. **Processing**: Veracity API processes the manuscript and checks citations

### File Processing

The plugin only processes files at the **manuscript submission stage** (file stage 2). Other file types (revisions, production files, etc.) are not processed.

## API Integration

### Base URL
```
https://veracity.groundedai.company/api/v0.1
```

### Endpoint Used

#### POST `/files/process`

Uploads a manuscript file for citation checking.

**Headers:**
- `X-Api-Key`: Your Veracity API key
- `Accept`: application/json

**Request:**
- Method: `POST`
- Content-Type: `multipart/form-data`
- Body: File upload as `file` parameter

**Response:**
```json
{
  "transaction_id": "string",
  "file_id": "string"
}
```

**Response Codes:**
- `200-299`: Success - File submitted successfully
- `400`: Bad request - Invalid file or parameters
- `401`: Unauthorized - Invalid or missing API key
- `500`: Server error - Veracity API error

## Data Storage

The plugin stores the following data in OJS settings:

### API Configuration
- **Setting**: `apiKey`
- **Storage**: Per-context (journal) setting
- **Purpose**: Authentication with Veracity API

### File Mappings
- **Setting Pattern**: `veracityFileMap_{submissionFileId}`
- **Format**: JSON
- **Contents**:
  ```json
  {
    "transaction_id": "uuid",
    "file_id": "uuid",
    "timestamp": "ISO 8601 datetime"
  }
  ```

## File Path Resolution

The plugin attempts to locate uploaded files using the following methods:

1. **Docker Default**: `/var/www/files/` + relative path
2. **OJS Config**: Uses `files_dir` from OJS configuration

This ensures compatibility with both containerized and traditional OJS installations.

## Supported File Types

| Extension | MIME Type |
|-----------|-----------|
| .pdf | application/pdf |
| .doc | application/msword |
| .docx | application/vnd.openxmlformats-officedocument.wordprocessingml.document |
| .txt | text/plain |
| .rtf | application/rtf |
| .odt | application/vnd.oasis.opendocument.text |

## Logging

The plugin writes detailed logs to the OJS error log, including:

- File processing events
- API communication status
- Success/failure notifications
- Error messages

Check your OJS error log for messages prefixed with `Veracity:`.

## Troubleshooting

### File Not Processing

1. **Check API Key**: Ensure valid API key is configured in plugin settings
2. **Verify File Stage**: Only manuscript files (stage 2) are processed
3. **Check Logs**: Review error logs for specific error messages
4. **File Access**: Ensure PHP has read access to uploaded files

### API Errors

- **401 Unauthorized**: Verify API key is correct
- **Timeout**: Check network connectivity to Veracity API
- **500 Errors**: Contact Veracity support

### Missing File Mappings

If transaction/file IDs are not being stored:
- Check OJS database permissions
- Verify plugin has write access to settings tables
- Review error logs for database errors

## Development

### Project Structure

```
veracity/
├── VeracityPlugin.php           # Main plugin class
├── version.xml                   # Plugin version info
├── classes/
│   ├── Constants.php            # Configuration constants
│   ├── ManuscriptHandler.php   # File processing logic
│   └── Settings/
│       ├── Actions.php          # Settings action handler
│       ├── Manage.php          # Settings management
│       └── SettingsForm.php    # Settings form
├── locale/
│   └── en/
│       └── locale.po           # English translations
└── templates/
    └── settings.tpl            # Settings template
```

### Key Classes

- **VeracityPlugin**: Main plugin registration and hooks
- **ManuscriptHandler**: Handles file upload events and API communication
- **Constants**: Centralized configuration values
- **SettingsForm**: User interface for API key configuration
