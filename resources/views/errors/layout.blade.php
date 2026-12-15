<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Nexora Tutor</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
        font-family:Inter,ui-sans-serif,system-ui,sans-serif;color:#13334c;
        background:radial-gradient(90% 120% at 100% 0%,rgba(54,195,215,.18),transparent 55%),#f4f7fa}
        .card{max-width:440px;width:100%;background:#fff;border-radius:24px;padding:40px 32px;text-align:center;
        box-shadow:0 1px 2px rgba(19,51,76,.04),0 8px 24px -8px rgba(19,51,76,.12);border:1px solid rgba(213,225,234,.7)}
        .code{display:inline-block;font-weight:800;font-size:13px;letter-spacing:.08em;color:#1d87a2;background:#ecfbfd;border-radius:999px;padding:6px 12px}
        h1{font-size:24px;margin:18px 0 8px}p{color:#2a5677;margin:0 0 24px;line-height:1.5}
        a{display:inline-block;background:#13334c;color:#fff;text-decoration:none;font-weight:600;font-size:14px;border-radius:12px;padding:11px 18px}
        a:hover{background:#1a4060}.brand{margin-top:28px;font-size:12px;color:#2a5677;opacity:.7}
    </style>
</head>
<body>
    <div class="card">
        <span class="code">@yield('code')</span>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a href="@yield('link', url('/'))">@yield('button', 'Go to the start')</a>
        <div class="brand">Nexora Tutor · NexoraIT</div>
    </div>
</body>
</html>
