<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('page_title', 'pyxa.ai')</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --bg: #0a0a0c;
      --panel: #16161a;
      --border: #2a2a2e;
      --muted: #5a5a5e;
      --subtle: #8a8a8d;
      --text: #ffffff;
      --purple: #7c3aed;
      --purple-hi: #8b5cf6;
    }
    html, body { height: 100%; }
    body {
      font-family: 'DM Sans', sans-serif;
      background: var(--bg);
      color: var(--text);
      min-height: 100vh;
      display: flex;
      overflow: hidden;
    }
    .auth-panel {
      width: 420px;
      flex-shrink: 0;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 40px 48px;
      overflow-y: auto;
      position: relative;
      z-index: 2;
    }
    .auth-inner {
      width: 100%;
      max-width: 320px;
      display: flex;
      flex-direction: column;
      align-items: center;
    }
    .logo-icon {
      width: 48px;
      height: 48px;
      border-radius: 14px;
      background: linear-gradient(135deg, #7c3aed, #6d28d9);
      display: flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 32px;
      box-shadow: 0 0 32px rgba(124,58,237,.45);
    }
    .logo-icon svg { width: 20px; height: 20px; color: #fff; }
    h1 {
      font-family: 'Syne', sans-serif;
      font-size: 26px;
      font-weight: 700;
      text-align: center;
      margin-bottom: 6px;
      letter-spacing: -.3px;
    }
    .sub {
      font-size: 13.5px;
      color: var(--subtle);
      text-align: center;
      margin-bottom: 28px;
    }
    form { width: 100%; display: flex; flex-direction: column; gap: 12px; }
    .field { position: relative; display: flex; align-items: center; }
    .field svg.icon {
      position: absolute;
      left: 14px;
      width: 16px;
      height: 16px;
      color: var(--muted);
      pointer-events: none;
      flex-shrink: 0;
    }
    input[type="email"], input[type="password"], input[type="text"] {
      width: 100%;
      height: 48px;
      padding: 0 40px 0 40px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--panel);
      color: var(--text);
      font-family: 'DM Sans', sans-serif;
      font-size: 14px;
      outline: none;
      transition: border-color .18s, box-shadow .18s;
    }
    input::placeholder { color: var(--muted); }
    input:focus {
      border-color: rgba(124,58,237,.55);
      box-shadow: 0 0 0 3px rgba(124,58,237,.12);
    }
    .toggle-pw {
      position: absolute;
      right: 14px;
      background: none;
      border: none;
      cursor: pointer;
      color: var(--muted);
      display: flex;
      align-items: center;
      padding: 0;
      transition: color .15s;
    }
    .toggle-pw:hover { color: var(--subtle); }
    .toggle-pw svg { width: 16px; height: 16px; }
    .btn-submit {
      width: 100%;
      height: 48px;
      border-radius: 10px;
      border: none;
      background: var(--purple);
      color: #fff;
      font-family: 'Syne', sans-serif;
      font-size: 14.5px;
      font-weight: 700;
      letter-spacing: .2px;
      cursor: pointer;
      transition: background .18s, box-shadow .18s, transform .1s;
      margin-top: 2px;
    }
    .btn-submit:hover {
      background: var(--purple-hi);
      box-shadow: 0 0 22px rgba(124,58,237,.4);
    }
    .btn-submit:active { transform: scale(.985); }
    .meta-link {
      font-size: 13.5px;
      text-align: center;
      margin-top: 14px;
    }
    .meta-link a {
      color: var(--text);
      font-weight: 600;
      text-decoration: underline;
      text-underline-offset: 3px;
    }
    .remember-wrap {
      width: 100%;
      margin-top: 2px;
      display: flex;
      align-items: center;
      gap: 8px;
      color: var(--subtle);
      font-size: 12.5px;
    }
    .remember-wrap input {
      accent-color: var(--purple);
      width: 14px;
      height: 14px;
    }
    .form-error {
      width: 100%;
      min-height: 18px;
      color: #fb7185;
      font-size: 12px;
      line-height: 1.4;
      margin-top: 2px;
    }
    .form-success {
      width: 100%;
      min-height: 18px;
      color: #86efac;
      font-size: 12px;
      line-height: 1.4;
      margin-top: 2px;
    }
    .tos {
      font-size: 11px;
      color: #4a4a4e;
      text-align: center;
      margin-top: 28px;
      line-height: 1.6;
      max-width: 300px;
    }
    .hero {
      flex: 1;
      position: relative;
      overflow: hidden;
      display: none;
    }
    @media (min-width: 1024px) { .hero { display: block; } }
    .hero-img {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      z-index: 0;
    }
    .hero-overlay {
      position: absolute;
      inset: 0;
      background: linear-gradient(to top, rgba(0,0,0,.85) 0%, rgba(0,0,0,.25) 50%, transparent 100%);
    }
    .hero-content {
      position: absolute;
      bottom: 0;
      left: 0;
      right: 0;
      padding: 40px;
      z-index: 2;
    }
    .hero-badge {
      display: flex;
      align-items: center;
      gap: 7px;
      margin-bottom: 12px;
    }
    .hero-badge svg { width: 13px; height: 13px; color: var(--purple-hi); }
    .hero-badge span {
      font-size: 12px;
      color: var(--purple-hi);
      font-weight: 600;
      letter-spacing: .04em;
    }
    .hero-title {
      font-family: 'Syne', sans-serif;
      font-size: 26px;
      font-weight: 700;
      color: #fff;
      margin-bottom: 10px;
      letter-spacing: -.2px;
    }
    .hero-desc {
      font-size: 14px;
      color: rgba(255,255,255,.65);
      max-width: 480px;
      line-height: 1.65;
      margin-bottom: 22px;
    }
    .tags {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .tag {
      padding: 6px 14px;
      border-radius: 999px;
      font-size: 12px;
      font-weight: 500;
      color: rgba(255,255,255,.8);
      background: rgba(255,255,255,.09);
      border: 1px solid rgba(255,255,255,.1);
      backdrop-filter: blur(6px);
    }
  </style>
  @yield('extra_head')
</head>
<body>
  <div class="auth-panel">
    <div class="auth-inner">
      <a href="{{ route('index') }}" class="logo-icon" aria-label="Go home">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M5 3l14 9-14 9V3z"/>
          <circle cx="18" cy="5" r="2" fill="currentColor" stroke="none"/>
          <circle cx="6" cy="19" r="1.5" fill="currentColor" stroke="none"/>
        </svg>
      </a>

      <h1>@yield('auth_heading')</h1>
      <p class="sub">@yield('auth_subheading')</p>

      @yield('auth_form')
      @yield('auth_links')

      <p class="tos">By continuing, I acknowledge the Privacy Policy and agree to the Terms of Use.</p>
    </div>
  </div>

  <div class="hero">
    <img src="{{ asset('auth-bg.jpg') }}" alt="pyxa.ai" class="hero-img" onload="document.getElementById('hero-fallback').style.display='none'" onerror="this.style.display='none'" />
    <div id="hero-fallback" style="position:absolute;inset:0;background:radial-gradient(ellipse at 60% 40%, #1e0a3c 0%, #0a0a0c 70%);z-index:0;"></div>
    <div class="hero-overlay" style="z-index:1;"></div>
    <div class="hero-content">
      <div class="hero-badge">
        <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 24 24">
          <path d="M12 2l2.09 6.26L20 10l-5.91 1.74L12 18l-2.09-6.26L4 10l5.91-1.74z"/>
        </svg>
        <span>AI Powered</span>
      </div>
      <h2 class="hero-title">{{ __('One Platform. Every AI Model You Need.') }}</h2>
      <p class="hero-desc">{{ __('Generate text, images, and videos with the world\'s best AI models then publish directly to social media, all in one place') }}</p>
      <div class="tags">
        <span class="tag">{{ __('Text Generation') }}</span>
        <span class="tag">{{ __('Image Generation') }}</span>
        <span class="tag">{{ __('Video Generation') }}</span>
        <span class="tag">{{ __('Social Publishing') }}</span>
        <span class="tag">{{ __('Multi-Model AI') }}</span>
      </div>
    </div>
  </div>

  @yield('auth_script')
</body>
</html>
