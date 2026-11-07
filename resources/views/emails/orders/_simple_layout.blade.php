<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            background-color: #f6f6f6;
            margin: 0;
            padding: 0;
        }

        .container {
            max-width: 600px;
            margin: 0 auto;
            background: #ffffff;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }

        .header {
            text-align: center;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }

        .logo {
            max-height: 60px;
            width: auto;
            margin-bottom: 15px;
        }

        .content {
            padding: 20px 0;
            color: #333;
            font-size: 14px;
            line-height: 1.6;
        }

        .highlight {
            background: #f8f9fa;
            border-radius: 6px;
            padding: 15px;
            margin: 15px 0;
        }

        .footer {
            text-align: center;
            margin-top: 30px;
            font-size: 12px;
            color: #999;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <img src="{{ asset('images/Pinakothiki-Logo-Header.png') }}" alt="Pinakothiki" class="logo">
            <h1>@yield('title')</h1>
        </div>

        <div class="content">
            @yield('body')
        </div>

        <div class="footer">
            <p>Do not reply to this email</p>
            <p>
                If you have any questions, contact us at
                <a href="mailto:{{ $supportEmail }}" style="color: #3b82f6; text-decoration: none;">
                    {{ $supportEmail }}
                </a>
            </p>
        </div>
    </div>
</body>

</html>
