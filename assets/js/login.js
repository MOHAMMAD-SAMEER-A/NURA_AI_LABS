$(function () {
  'use strict';

  const TOKEN_KEY = 'nura_auth_token';

  // Landing page (index.html) quick-access session detection
  const $indexAuthState = $('#indexAuthState');
  if ($indexAuthState.length > 0) {
    const existingToken = localStorage.getItem(TOKEN_KEY);
    if (existingToken) {
      $indexAuthState.removeClass('d-none');
      $('#navAuthProfile').removeClass('d-none');
      $('#navGuestLogin, #navGuestRegister').addClass('d-none');
    }
    return;
  }

  // Login page (login.html)
  const $form = $('#loginForm');
  if ($form.length === 0) {
    return;
  }

  const $identifier = $('#identifier');
  const $password = $('#password');
  const $passwordFeedback = $('#loginPasswordFeedback');
  const $alert = $('#loginAlert');
  const $sessionBanner = $('#sessionCheckingBanner');
  const $submitBtn = $('#loginSubmitBtn');
  const $spinner = $('#loginSpinner');
  const $btnText = $('#loginBtnText');
  const $togglePassword = $('#toggleLoginPassword');

  function showAlert(type, message) {
    $alert
      .removeClass('d-none alert-danger alert-success alert-info alert-warning')
      .addClass('alert-' + type)
      .text(message);
  }

  function hideAlert() {
    $alert.addClass('d-none').text('');
  }

  function setLoading(isLoading) {
    $submitBtn.prop('disabled', isLoading);
    $spinner.toggleClass('d-none', !isLoading);
    $btnText.text(isLoading ? 'Signing In...' : 'Sign In');
  }

  // Auto-validate existing token on login.html
  const storedToken = localStorage.getItem(TOKEN_KEY);
  if (storedToken) {
    $sessionBanner.removeClass('d-none');
    $submitBtn.prop('disabled', true);

    $.ajax({
      url: 'php/profile.php',
      method: 'GET',
      dataType: 'json',
      headers: {
        Authorization: 'Bearer ' + storedToken
      }
    })
      .done(function (response) {
        if (response && response.status === 'success') {
          window.location.replace('profile.html');
          return;
        }
        localStorage.removeItem(TOKEN_KEY);
        $sessionBanner.addClass('d-none');
        $submitBtn.prop('disabled', false);
      })
      .fail(function (xhr) {
        if (xhr.status === 401 || xhr.status === 403) {
          localStorage.removeItem(TOKEN_KEY);
        }
        $sessionBanner.addClass('d-none');
        $submitBtn.prop('disabled', false);
      });
  }

  // Show/hide password toggle (zero inline onclick)
  $togglePassword.on('click', function () {
    const isHidden = $password.attr('type') === 'password';
    $password.attr('type', isHidden ? 'text' : 'password');
    $togglePassword
      .attr('aria-label', isHidden ? 'Hide password' : 'Show password')
      .find('i')
      .toggleClass('bi-eye', !isHidden)
      .toggleClass('bi-eye-slash', isHidden);
  });

  $identifier.on('input', function () {
    if ($identifier.hasClass('is-invalid') && $identifier.val().trim().length > 0) {
      $identifier.removeClass('is-invalid');
    }
  });

  $password.on('input', function () {
    if ($password.hasClass('is-invalid') && $password.val().length > 0) {
      $password.removeClass('is-invalid');
      $passwordFeedback.addClass('d-none');
    }
  });

  $form.on('submit', function (e) {
    e.preventDefault();
    hideAlert();

    const identifierVal = ($identifier.val() || '').trim();
    const passwordVal = $password.val() || '';
    let hasError = false;

    if (!identifierVal) {
      $identifier.addClass('is-invalid');
      hasError = true;
    } else {
      $identifier.removeClass('is-invalid');
    }

    if (!passwordVal) {
      $password.addClass('is-invalid');
      $passwordFeedback.removeClass('d-none');
      hasError = true;
    } else {
      $password.removeClass('is-invalid');
      $passwordFeedback.addClass('d-none');
    }

    if (hasError) {
      $form.find('.is-invalid').first().trigger('focus');
      return;
    }

    setLoading(true);

    $.ajax({
      url: 'php/login.php',
      method: 'POST',
      contentType: 'application/json; charset=utf-8',
      dataType: 'json',
      data: JSON.stringify({
        identifier: identifierVal,
        password: passwordVal
      })
    })
      .done(function (response) {
        if (response && response.status === 'success' && response.data && response.data.token) {
          localStorage.setItem(TOKEN_KEY, response.data.token);
          showAlert('success', 'Signed in successfully. Opening your profile...');
          window.location.href = 'profile.html';
          return;
        }
        showAlert('danger', 'Unexpected response from authentication server.');
        setLoading(false);
      })
      .fail(function (xhr) {
        let errorMsg = 'Invalid credentials. Please check your username/email and password.';
        if (xhr.responseJSON && xhr.responseJSON.message) {
          errorMsg = xhr.responseJSON.message;
        } else if (xhr.status === 0) {
          errorMsg = 'Network error. Unable to reach authentication endpoint.';
        }
        showAlert('danger', errorMsg);
        setLoading(false);
      });
  });
});
