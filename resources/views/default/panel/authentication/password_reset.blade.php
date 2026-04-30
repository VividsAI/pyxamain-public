@extends('panel.authentication.layout.custom_auth')

@section('page_title', 'pyxa.ai - Forgot Password')
@section('auth_heading', 'Forgot Password')
@section('auth_subheading', 'Enter your email to receive reset instructions')

@section('auth_form')
  <form id="password-reset-form" onsubmit="handlePasswordReset(event)">
    <div class="field">
      <svg class="icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
      </svg>
      <input id="password_reset_email" type="email" placeholder="you@example.com" required autocomplete="email" />
    </div>
    <button type="submit" class="btn-submit" id="password-reset-btn">Send Instructions</button>
    <p id="password-reset-error" class="form-error"></p>
    <p id="password-reset-success" class="form-success"></p>
  </form>
@endsection

@section('auth_links')
  <p class="meta-link">
    <a href="{{ route('login') }}">Back to Sign In</a>
  </p>
@endsection

@section('auth_script')
  <script>
    function handlePasswordReset(e) {
      e.preventDefault();
      const btn = document.getElementById('password-reset-btn');
      const errorEl = document.getElementById('password-reset-error');
      const successEl = document.getElementById('password-reset-success');
      const email = document.getElementById('password_reset_email').value.trim();
      const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

      errorEl.textContent = '';
      successEl.textContent = '';
      btn.disabled = true;
      btn.textContent = 'Please wait...';

      const formData = new FormData();
      formData.append('email', email);

      fetch('/forgot-password', {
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
            const msg = data?.errors?.email?.[0] || data?.message || 'Request failed. Please try again.';
            throw new Error(msg);
          }
          successEl.textContent = data?.message || 'Password reset link sent. Please check your inbox.';
          document.getElementById('password_reset_email').value = '';
        })
        .catch((err) => {
          errorEl.textContent = err.message;
        })
        .finally(() => {
          btn.disabled = false;
          btn.textContent = 'Send Instructions';
        });
    }
  </script>
@endsection
