<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            background-color: #f3f4f6;
            margin: 0;
            padding: 0;
        }

        .container {
            max-width: 600px;
            margin: 0 auto;
            background: #ffffff;
            padding: 0;
            border-radius: 8px;
            margin-top: 30px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }

        .header {
            background-color: #171717;
            color: #ffffff;
            padding: 20px;
            text-align: center;
        }

        .header h1 {
            margin: 0;
            font-size: 20px;
            font-weight: 600;
        }

        .content {
            padding: 30px;
        }

        .alert-box {
            background-color: #f5f5f5;
            border: 1px solid #e5e5e5;
            color: #262626;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 25px;
            text-align: center;
            font-size: 16px;
            font-weight: 500;
        }

        .info-row {
            border-bottom: 1px solid #f3f4f6;
            padding: 10px 0;
        }

        .label {
            font-size: 13px;
            text-transform: uppercase;
            color: #9ca3af;
            letter-spacing: 0.5px;
            font-weight: 600;
            display: inline-block;
            width: 140px;
        }

        .value {
            font-size: 15px;
            color: #1f2937;
            font-weight: 500;
        }

        .btn-container {
            text-align: center;
            margin-top: 30px;
        }

        .btn {
            display: inline-block;
            background-color: #171717;
            color: #ffffff;
            padding: 12px 24px;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
            font-size: 14px;
        }

        .footer {
            background-color: #f9fafb;
            padding: 20px;
            text-align: center;
            font-size: 12px;
            color: #9ca3af;
            border-top: 1px solid #e5e7eb;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>New Newsletter Subscriber</h1>
        </div>

        <div class="content">
            <div class="alert-box">
                Someone has confirmed their subscription to the newsletter.
            </div>

            <div class="info-row">
                <span class="label">Email</span>
                <span class="value">{{ $subscriber->email }}</span>
            </div>

            @if($userName)
            <div class="info-row">
                <span class="label">Customer</span>
                <span class="value">{{ $userName }}</span>
            </div>
            @endif

            <div class="info-row">
                <span class="label">Signed up via</span>
                <span class="value" style="text-transform: capitalize;">{{ $subscriber->source }}</span>
            </div>

            <div class="info-row">
                <span class="label">Confirmed at</span>
                <span class="value">{{ $subscriber->confirmed_at?->format('Y-m-d H:i') }}</span>
            </div>

            <div class="btn-container">
                <a href="{{ $subscribersUrl }}" class="btn">View subscribers</a>
            </div>
        </div>

        <div class="footer">
            Time: {{ now()->format('Y-m-d H:i:s') }}
        </div>
    </div>
</body>

</html>
