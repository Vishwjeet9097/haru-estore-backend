<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <meta http-equiv="refresh" content="3;url={{ $targetUrl }}" />
    <title>Vishu eStore — Redirecting to vishuestore.com</title>
    <link rel="canonical" href="{{ $targetUrl }}" />
    <link rel="icon" href="/favicon.ico" />
    <style>
      :root {
        color-scheme: light;
      }
      * {
        box-sizing: border-box;
      }
      body {
        margin: 0;
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 24px;
        background: radial-gradient(circle at top left, #f3dfd6 0%, #faf5f1 48%, #ede5f5 100%);
        color: #2a2128;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
      }
      .card {
        width: 100%;
        max-width: 480px;
        background: #fffdfb;
        border: 1px solid #e6dad0;
        border-radius: 24px;
        padding: 36px 32px;
        text-align: center;
        box-shadow: 0 22px 48px -28px rgba(42, 33, 40, 0.28);
      }
      .logo {
        height: 48px;
        width: auto;
        margin: 0 auto 18px;
        display: block;
      }
      .badge {
        display: inline-block;
        padding: 6px 14px;
        border-radius: 999px;
        background: #f5effa;
        border: 1px solid #e1d4ee;
        color: #5b3b78;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        margin-bottom: 14px;
      }
      h1 {
        margin: 0 0 10px;
        font-family: Georgia, "Times New Roman", serif;
        font-size: 26px;
        line-height: 1.25;
        color: #2a2128;
      }
      p {
        margin: 0 0 24px;
        font-size: 15px;
        line-height: 1.6;
        color: #655962;
      }
      .cta {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 13px 26px;
        border-radius: 999px;
        background: #5b3b78;
        color: #ffffff;
        font-size: 15px;
        font-weight: 600;
        text-decoration: none;
        transition: background 0.15s ease, transform 0.15s ease;
      }
      .cta:hover {
        background: #492e62;
        transform: translateY(-1px);
      }
      .meta {
        margin-top: 20px;
        font-size: 13px;
        color: #847780;
      }
      .meta a {
        color: #5b3b78;
        font-weight: 600;
        text-decoration: none;
      }
    </style>
  </head>
  <body>
    <main class="card">
      <img class="logo" src="/assets/brand/haru-logo-horizontal.png" alt="Vishu eStore" />
      <div class="badge">Vishu eStore API</div>
      <h1>Redirecting to our storefront</h1>
      <p>
        You visited the backend domain. We are taking you to the official Vishu eStore storefront in
        <strong id="countdown">3</strong>s.
      </p>
      <a class="cta" href="{{ $targetUrl }}" rel="noopener">
        Continue to vishuestore.com &rarr;
      </a>
      <div class="meta">
        Destination: <a href="{{ $targetUrl }}">{{ $targetUrl }}</a>
      </div>
    </main>

    <script>
      (function () {
        var target = @json($targetUrl);
        var seconds = 3;
        var el = document.getElementById('countdown');
        var timer = setInterval(function () {
          seconds -= 1;
          if (el && seconds >= 0) {
            el.textContent = String(seconds);
          }
          if (seconds <= 0) {
            clearInterval(timer);
            window.location.replace(target);
          }
        }, 1000);
      })();
    </script>
  </body>
</html>
