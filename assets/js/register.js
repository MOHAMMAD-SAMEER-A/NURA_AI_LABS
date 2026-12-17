$(function () {
  'use strict';

  const USERNAME_REGEX = /^[a-zA-Z0-9_]{3,30}$/;
  const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  const $form = $('#registerForm');
  const $username = $('#username');
  const $email = $('#email');
  const $password = $('#password');
  const $confirmPassword = $('#confirm_password');
  const $passwordFeedback = $('#passwordFeedback');
  const $strengthBar = $('#passwordStrengthBar');
  const $strengthText = $('#passwordStrengthText');
  const $alert = $('#registerAlert');
  const $submitBtn = $('#registerSubmitBtn');
  const $spinner = $('#registerSpinner');
  const $btnText = $('#registerBtnText');
  const $togglePassword = $('#toggleRegisterPassword');

  function showAlert(type, message) {
    $alert
      .removeClass('d-none alert-danger alert-success alert-info alert-warning')
      .addClass('alert-' + type)
      .text(message);
  }

  function hideAlert() {
    $alert.addClass('d-none').text('');
  }

  function evaluatePasswordStrength(val) {
    if (!val) {
      return { level: 0, label: 'Enter password' };
    }
    let score = 0;
    if (val.length >= 8) score += 1;
    if (val.length >= 12) score += 1;
    if (/[a-z]/.test(val) && /[A-Z]/.test(val)) score += 1;
    if (/[0-9]/.test(val)) score += 1;
    if (/[^A-Za-z0-9]/.test(val)) score += 1;

    const normalized = Math.min(4, Math.max(1, Math.ceil((score / 5) * 4)));
    const labels = {
      1: 'Weak',
      2: 'Fair',
      3: 'Good',
      4: 'Strong'
    };
    return { level: normalized, label: labels[normalized] };
  }

  function updateStrengthMeter() {
    const val = $password.val() || '';
    const result = evaluatePasswordStrength(val);
    $strengthBar
      .removeClass('strength-level-0 strength-level-1 strength-level-2 strength-level-3 strength-level-4')
      .addClass('strength-level-' + result.level);
    $strengthText.text(result.label);
  }

  function validateUsername() {
    const val = ($username.val() || '').trim();
    const valid = USERNAME_REGEX.test(val);
    $username.toggleClass('is-invalid', !valid).toggleClass('is-valid', valid);
    return valid;
  }

  function validateEmail() {
    const val = ($email.val() || '').trim();
    const valid = val.length <= 120 && EMAIL_REGEX.test(val);
    $email.toggleClass('is-invalid', !valid).toggleClass('is-valid', valid);
    return valid;
  }

  function validatePassword() {
    const val = $password.val() || '';
    const valid = val.length >= 8 && /[A-Za-z]/.test(val) && /[0-9]/.test(val);
    $password.toggleClass('is-invalid', !valid).toggleClass('is-valid', valid);
    $passwordFeedback.toggleClass('d-none', valid);
    return valid;
  }

  function validateConfirmPassword() {
    const passVal = $password.val() || '';
    const confirmVal = $confirmPassword.val() || '';
    const valid = confirmVal.length > 0 && confirmVal === passVal;
    $confirmPassword.toggleClass('is-invalid', !valid).toggleClass('is-valid', valid);
    return valid;
  }

  function setLoading(isLoading) {
    $submitBtn.prop('disabled', isLoading);
    $spinner.toggleClass('d-none', !isLoading);
    $btnText.text(isLoading ? 'Creating Account...' : 'Create Account');
  }

  $togglePassword.on('click', function () {
    const isHidden = $password.attr('type') === 'password';
    $password.attr('type', isHidden ? 'text' : 'password');
    $togglePassword
      .attr('aria-label', isHidden ? 'Hide password' : 'Show password')
      .find('i')
      .toggleClass('bi-eye', !isHidden)
      .toggleClass('bi-eye-slash', isHidden);
  });

  $username.on('input blur', function () {
    if ($username.val().length > 0 || $username.hasClass('is-invalid')) {
      validateUsername();
    }
  });

  $email.on('input blur', function () {
    if ($email.val().length > 0 || $email.hasClass('is-invalid')) {
      validateEmail();
    }
  });

  $password.on('input', function () {
    updateStrengthMeter();
    if ($password.hasClass('is-invalid') || $password.val().length >= 8) {
      validatePassword();
    }
    if ($confirmPassword.val().length > 0) {
      validateConfirmPassword();
    }
  });

  $confirmPassword.on('input blur', function () {
    if ($confirmPassword.val().length > 0 || $confirmPassword.hasClass('is-invalid')) {
      validateConfirmPassword();
    }
  });

  $form.on('submit', function (e) {
    e.preventDefault();
    hideAlert();

    const isUserValid = validateUsername();
    const isEmailValid = validateEmail();
    const isPassValid = validatePassword();
    const isConfirmValid = validateConfirmPassword();

    if (!isUserValid || !isEmailValid || !isPassValid || !isConfirmValid) {
      const $firstInvalid = $form.find('.is-invalid').first();
      if ($firstInvalid.length) {
        $firstInvalid.trigger('focus');
      }
      showAlert('danger', 'Please correct the highlighted fields before continuing.');
      return;
    }

    const payload = {
      username: $username.val().trim(),
      email: $email.val().trim(),
      password: $password.val()
    };

    setLoading(true);

    $.ajax({
      url: 'php/register.php',
      method: 'POST',
      contentType: 'application/json; charset=utf-8',
      dataType: 'json',
      data: JSON.stringify(payload)
    })
      .done(function (response) {
        const msg = (response && response.message) ? response.message : 'Account created successfully.';
        showAlert('success', msg + ' Redirecting to sign in...');
        $form.find('input, button').prop('disabled', true);
        setTimeout(function () {
          window.location.href = 'login.html';
        }, 1200);
      })
      .fail(function (xhr) {
        let errorMsg = 'Unable to create account. Please try again.';
        if (xhr.responseJSON && xhr.responseJSON.message) {
          errorMsg = xhr.responseJSON.message;
        } else if (xhr.status === 0) {
          errorMsg = 'Network error. Please ensure the server is reachable.';
        }
        showAlert('danger', errorMsg);
        setLoading(false);
      });
  });
});
