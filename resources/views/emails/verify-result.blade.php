<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Email Verification · Vishu eStore</title>
  </head>
  <body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#FAF5F1;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#3D3028;">
    <div style="max-width:440px;width:100%;background:#FFFDFB;border:1px solid #E8DDD4;border-radius:26px;padding:36px 28px;text-align:center;box-shadow:0 18px 40px -24px rgba(61,48,40,0.3);">
      <div style="display:inline-block;padding:6px 14px;border-radius:999px;background:{{ $success ? '#EEF3EC' : '#FDF2F0' }};border:1px solid {{ $success ? '#D1DEC9' : '#EDC9C1' }};color:{{ $success ? '#5F5C3F' : '#A9543F' }};font-size:12px;font-weight:700;margin-bottom:14px;">
        {{ $success ? 'Email Confirmed' : 'Link Expired or Invalid' }}
      </div>
      <h1 style="margin:0 0 10px;font-family:Georgia,'Times New Roman',serif;font-size:28px;font-weight:700;color:#3D3028;">
        {{ $title }}
      </h1>
      <p style="margin:0 0 24px;font-size:14px;line-height:1.6;color:#6F625A;">
        {{ $message }}
      </p>
      <a href="{{ $redirectUrl }}" style="display:inline-block;padding:12px 28px;border-radius:999px;background:#A9543F;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:600;">
        Open Vishu eStore Account
      </a>
    </div>
  </body>
</html>
