@extends('panel.authentication.layout.custom_auth')

@section('page_title', 'pyxa.ai - Sign In')
@section('auth_heading', 'Welcome to pyxa.ai')
@section('auth_subheading', 'Sign in and continue creating')

@section('auth_form')
  <form id="auth-form" onsubmit="handleSubmit(event)">
    <input id="plan" type="hidden" value="{{ $plan }}">
    <div class="field">
      <svg class="icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
      </svg>
      <input id="email-input" type="email" placeholder="you@example.com" required autocomplete="email" />
    </div>

    <div class="field">
      <svg class="icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <rect x="3" y="11" width="18" height="11" rx="2" ry="2" stroke-linecap="round" stroke-linejoin="round"/>
        <path stroke-linecap="round" stroke-linejoin="round" d="M7 11V7a5 5 0 0110 0v4"/>
      </svg>
      <input id="pw-input" type="password" placeholder="Enter your password" required autocomplete="current-password" />
      <button type="button" class="toggle-pw" onclick="togglePassword()">
        <svg id="eye-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
          <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
        </svg>
        <svg id="eye-off-icon" style="display:none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.477 0-8.268-2.943-9.542-7a9.77 9.77 0 012.183-3.647M6.343 6.343A9.955 9.955 0 0112 5c4.477 0 8.268 2.943 9.542 7a9.973 9.973 0 01-4.21 5.23M15 12a3 3 0 01-3 3m0 0a3 3 0 01-3-3m3 3v.01M3 3l18 18"/>
        </svg>
      </button>
    </div>

    <button type="submit" class="btn-submit">Sign In</button>
    <label class="remember-wrap" for="remember">
      <input id="remember" type="checkbox">
      <span>Remember me</span>
    </label>
    <p id="form-error" class="form-error"></p>
  </form>
@endsection

@section('auth_links')
  <p class="meta-link">
    <a href="{{ route('forgot_password') }}">Forgot Password</a>
  </p>
@endsection

@section('auth_script')
  <script>
    let pwVisible = false;
    function togglePassword() {
      pwVisible = !pwVisible;
      const input = document.getElementById('pw-input');
      const eyeOn = document.getElementById('eye-icon');
      const eyeOff = document.getElementById('eye-off-icon');
      input.type = pwVisible ? 'text' : 'password';
      eyeOn.style.display = pwVisible ? 'none' : 'block';
      eyeOff.style.display = pwVisible ? 'block' : 'none';
    }

    function handleSubmit(e) {
      e.preventDefault();
      const submitBtn = document.querySelector('.btn-submit');
      const errorEl = document.getElementById('form-error');
      const email = document.getElementById('email-input').value.trim();
      const password = document.getElementById('pw-input').value;
      const remember = document.getElementById('remember').checked;
      const plan = document.getElementById('plan').value;
      const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

      errorEl.textContent = '';
      submitBtn.disabled = true;
      submitBtn.textContent = 'Please wait...';

      const formData = new FormData();
      formData.append('email', email);
      formData.append('password', password);
      formData.append('remember', remember ? '1' : '0');
      formData.append('plan', plan ?? '');

      fetch('/login', {
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
      })
        .then(async (response) => {
          const data = await response.json().catch(() => ({}));
          if (!response.ok) {
            const msg = data?.errors?.[0] || data?.message || 'Login failed. Please try again.';
            throw new Error(msg);
          }
          if (data?.link) {
            window.location.href = data.link;
            return;
          }
          throw new Error('Login succeeded but redirect link is missing.');
        })
        .catch((err) => {
          errorEl.textContent = err.message;
          submitBtn.disabled = false;
          submitBtn.textContent = 'Sign In';
        });
    }
  </script>
@endsection
