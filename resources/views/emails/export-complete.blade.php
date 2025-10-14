<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Export Complete</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            background-color: #4CAF50;
            color: white;
            padding: 20px;
            text-align: center;
            border-radius: 5px 5px 0 0;
        }
        .content {
            background-color: #f9f9f9;
            padding: 20px;
            border: 1px solid #ddd;
            border-radius: 0 0 5px 5px;
        }
        .button {
            display: inline-block;
            padding: 12px 24px;
            background-color: #4CAF50;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            margin: 20px 0;
        }
        .info {
            background-color: #e7f3ff;
            padding: 15px;
            border-left: 4px solid #2196F3;
            margin: 15px 0;
        }
        .footer {
            text-align: center;
            margin-top: 20px;
            color: #666;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>✓ Export Completed Successfully</h1>
    </div>

    <div class="content">
        <p>Hello,</p>

        <p>Your monitoring activities export has been completed successfully!</p>

        <div class="info">
            <strong>Export Details:</strong><br>
            <strong>Filename:</strong> {{ $filename }}<br>
            <strong>Total Records:</strong> {{ number_format($totalRecords) }}<br>
            <strong>Export Type:</strong> {{ ucfirst(str_replace('_', ' ', $exportType)) }}
        </div>

        <p>You can download your export file using the link below:</p>

        <div style="text-align: center;">
            <a href="{{ $downloadUrl }}" class="button">Download Export File</a>
        </div>

        <p><small>Direct link: <a href="{{ $downloadUrl }}">{{ $downloadUrl }}</a></small></p>

        <p><strong>Note:</strong> The file will be available for download for 7 days.</p>
    </div>

    <div class="footer">
        <p>This is an automated message from SETBC Monitoring System</p>
    </div>
</body>
</html>
