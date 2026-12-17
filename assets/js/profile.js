$(function () {
  'use strict';

  const TOKEN_KEY = 'nura_auth_token';
  const MAX_INTERESTS = 20;
  const MAX_INTEREST_LEN = 40;

  const token = localStorage.getItem(TOKEN_KEY);
  if (!token) {
    window.location.replace('login.html');
    return;
  }

  const $loading = $('#profileLoading');
  const $loadError = $('#profileLoadError');
  const $content = $('#profileContent');
  const $profileAlert = $('#profileAlert');

  const $avatar = $('#profileAvatar');
  const $displayTitle = $('#displayTitle');
  const $displayUsername = $('#displayUsername');
  const $accountUserId = $('#accountUserId');
  const $accountUsername = $('#accountUsername');
  const $accountEmail = $('#accountEmail');
  const $accountCreatedAt = $('#accountCreatedAt');
  const $profileUpdatedAt = $('#profileUpdatedAt');
  const $sessionTtlBadge = $('#sessionTtlBadge');
  const $sessionTtlMeta = $('#sessionTtlMeta');

  const $form = $('#profileForm');
  const $fullName = $('#full_name');
  const $age = $('#age');
  const $location = $('#location');
  const $bio = $('#bio');
  const $bioCharCount = $('#bioCharCount');
  const $interestInput = $('#interestInput');
  const $addInterestBtn = $('#addInterestBtn');
  const $interestsContainer = $('#interestsContainer');

  const $saveBtn = $('#saveProfileBtn');
  const $saveSpinner = $('#saveProfileSpinner');
  const $saveBtnText = $('#saveProfileBtnText');
  const $logoutBtn = $('#logoutBtn');
  const $logoutSpinner = $('#logoutSpinner');
  const $logoutIcon = $('#logoutIcon');

  let interests = [];
  let cachedUsername = '';

  function clearAuthAndRedirect() {
    localStorage.removeItem(TOKEN_KEY);
    window.location.replace('login.html');
  }

  function showProfileAlert(type, message) {
    $profileAlert
      .removeClass('d-none alert-danger alert-success alert-info alert-warning')
      .addClass('alert-' + type)
      .text(message);
  }

  function hideProfileAlert() {
    $profileAlert.addClass('d-none').text('');
  }

  function formatTtl(seconds) {
    const num = parseInt(seconds, 10);
    if (isNaN(num) || num <= 0) {
      return 'Active';
    }
    const hrs = Math.floor(num / 3600);
    const mins = Math.floor((num % 3600) / 60);
    if (hrs > 0) {
      return hrs + 'h ' + mins + 'm remaining';
    }
    return Math.max(1, mins) + 'm remaining';
  }

  function formatTimestamp(ts) {
    if (!ts) {
      return 'Not yet updated';
    }
    const normalized = String(ts).trim().replace(' ', 'T');
    const withTz = /([zZ]|[+-]\d{2}:?\d{2})$/.test(normalized) ? normalized : normalized + 'Z';
    const parsed = new Date(withTz);
    if (isNaN(parsed.getTime())) {
      return String(ts);
    }
    return parsed.toLocaleString(undefined, {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit'
    });
  }

  function computeInitials(fullName, username) {
    const source = (fullName || username || 'N').trim();
    const parts = source.split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
      return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return source.slice(0, 2).toUpperCase();
  }

  function updateBioCounter() {
    const len = ($bio.val() || '').length;
    $bioCharCount.text(len + ' / 500');
  }

  function renderInterests() {
    $interestsContainer.empty();
    if (interests.length === 0) {
      $interestsContainer.append(
        $('<span>')
          .addClass('interests-empty-note')
          .text('No interests added yet. Type a topic above and press Enter or Add.')
      );
      return;
    }

    interests.forEach(function (tag, idx) {
      const $pill = $('<span>').addClass('interest-tag');
      const $label = $('<span>').text(tag);
      const $removeBtn = $('<button>')
        .attr('type', 'button')
        .attr('data-index', idx)
        .attr('aria-label', 'Remove ' + tag)
        .addClass('interest-remove-btn')
        .html('&times;');

      $pill.append($label, $removeBtn);
      $interestsContainer.append($pill);
    });
  }

  function addInterest(raw) {
    const cleaned = String(raw || '').replace(/,/g, '').trim();
    if (!cleaned) {
      return;
    }
    if (cleaned.length > MAX_INTEREST_LEN) {
      showProfileAlert('warning', 'Each interest tag must be 40 characters or fewer.');
      return;
    }
    if (interests.length >= MAX_INTERESTS) {
      showProfileAlert('warning', 'You can add up to 20 interests.');
      return;
    }
    const exists = interests.some(function (item) {
      return item.toLowerCase() === cleaned.toLowerCase();
    });
    if (exists) {
      $interestInput.val('');
      return;
    }
    hideProfileAlert();
    interests.push(cleaned);
    $interestInput.val('');
    renderInterests();
  }

  function populateProfile(data) {
    cachedUsername = data.username || '';
    const fullName = data.full_name || '';

    $avatar.text(computeInitials(fullName, cachedUsername));
    $displayTitle.text(fullName || cachedUsername || 'User');
    $displayUsername.text(cachedUsername ? '@' + cachedUsername : '');

    $accountUserId.text(data.user_id !== undefined && data.user_id !== null ? '#' + data.user_id : '-');
    $accountUsername.text(cachedUsername || '-');
    $accountEmail.text(data.email || '-');
    $accountCreatedAt.text(formatTimestamp(data.created_at));
    $profileUpdatedAt.text(formatTimestamp(data.updated_at));

    const ttlText = formatTtl(data.session_ttl);
    $sessionTtlBadge.text('Redis · ' + ttlText);
    $sessionTtlMeta.text(ttlText);

    $fullName.val(fullName);
    $age.val(data.age !== null && data.age !== undefined ? data.age : '');
    $location.val(data.location || '');
    $bio.val(data.bio || '');
    updateBioCounter();

    interests = Array.isArray(data.interests)
      ? data.interests.map(function (item) { return String(item).trim(); }).filter(Boolean)
      : [];
    renderInterests();
  }

  function setSaveLoading(isLoading) {
    $saveBtn.prop('disabled', isLoading);
    $saveSpinner.toggleClass('d-none', !isLoading);
    $saveBtnText.text(isLoading ? 'Saving...' : 'Save Profile');
  }

  function validateProfileForm() {
    let valid = true;

    const fullNameVal = ($fullName.val() || '').trim();
    if (fullNameVal.length > 100) {
      $fullName.addClass('is-invalid');
      valid = false;
    } else {
      $fullName.removeClass('is-invalid');
    }

    const ageRaw = ($age.val() || '').trim();
    if (ageRaw !== '') {
      const ageNum = Number(ageRaw);
      if (!Number.isInteger(ageNum) || ageNum < 13 || ageNum > 120) {
        $age.addClass('is-invalid');
        valid = false;
      } else {
        $age.removeClass('is-invalid');
      }
    } else {
      $age.removeClass('is-invalid');
    }

    const locationVal = ($location.val() || '').trim();
    if (locationVal.length > 100) {
      $location.addClass('is-invalid');
      valid = false;
    } else {
      $location.removeClass('is-invalid');
    }

    const bioVal = ($bio.val() || '').trim();
    if (bioVal.length > 500) {
      $bio.addClass('is-invalid');
      valid = false;
    } else {
      $bio.removeClass('is-invalid');
    }

    return valid;
  }

  function loadProfile() {
    $.ajax({
      url: 'php/profile.php',
      method: 'GET',
      dataType: 'json',
      headers: {
        Authorization: 'Bearer ' + token
      }
    })
      .done(function (response) {
        if (response && response.status === 'success' && response.data) {
          populateProfile(response.data);
          $loading.addClass('d-none');
          $content.removeClass('d-none');
          return;
        }
        $loading.addClass('d-none');
        $loadError.removeClass('d-none').text('Unexpected profile response from server.');
      })
      .fail(function (xhr) {
        if (xhr.status === 401 || xhr.status === 403) {
          clearAuthAndRedirect();
          return;
        }
        let msg = 'Failed to load profile data.';
        if (xhr.responseJSON && xhr.responseJSON.message) {
          msg = xhr.responseJSON.message;
        }
        $loading.addClass('d-none');
        $loadError.removeClass('d-none').text(msg);
      });
  }

  $bio.on('input', updateBioCounter);

  $addInterestBtn.on('click', function () {
    addInterest($interestInput.val());
    $interestInput.trigger('focus');
  });

  $interestInput.on('keydown', function (e) {
    if (e.key === 'Enter' || e.key === ',') {
      e.preventDefault();
      addInterest($interestInput.val());
    }
  });

  $interestsContainer.on('click', '.interest-remove-btn', function () {
    const idx = parseInt($(this).attr('data-index'), 10);
    if (!isNaN(idx) && idx >= 0 && idx < interests.length) {
      interests.splice(idx, 1);
      renderInterests();
    }
  });

  $form.on('submit', function (e) {
    e.preventDefault();
    hideProfileAlert();

    // If user typed a pending tag in the interest input without clicking Add, include it cleanly
    const pendingTag = ($interestInput.val() || '').trim();
    if (pendingTag) {
      addInterest(pendingTag);
    }

    if (!validateProfileForm()) {
      showProfileAlert('danger', 'Please fix the highlighted fields before saving.');
      return;
    }

    const ageRaw = ($age.val() || '').trim();
    const payload = {
      full_name: ($fullName.val() || '').trim(),
      age: ageRaw === '' ? null : parseInt(ageRaw, 10),
      location: ($location.val() || '').trim(),
      bio: ($bio.val() || '').trim(),
      interests: interests
    };

    setSaveLoading(true);

    $.ajax({
      url: 'php/profile.php',
      method: 'POST',
      contentType: 'application/json; charset=utf-8',
      dataType: 'json',
      headers: {
        Authorization: 'Bearer ' + token
      },
      data: JSON.stringify(payload)
    })
      .done(function (response) {
        if (response && response.status === 'success') {
          if (response.data) {
            populateProfile(response.data);
          }
          showProfileAlert('success', (response.message || 'Profile updated successfully.'));
        } else {
          showProfileAlert('danger', 'Unexpected response while saving profile.');
        }
        setSaveLoading(false);
      })
      .fail(function (xhr) {
        if (xhr.status === 401 || xhr.status === 403) {
          clearAuthAndRedirect();
          return;
        }
        let msg = 'Unable to save profile changes.';
        if (xhr.responseJSON && xhr.responseJSON.message) {
          msg = xhr.responseJSON.message;
        }
        showProfileAlert('danger', msg);
        setSaveLoading(false);
      });
  });

  $logoutBtn.on('click', function () {
    $logoutBtn.prop('disabled', true);
    $logoutSpinner.removeClass('d-none');
    $logoutIcon.addClass('d-none');

    $.ajax({
      url: 'php/profile.php',
      method: 'DELETE',
      dataType: 'json',
      headers: {
        Authorization: 'Bearer ' + token
      }
    }).always(function () {
      clearAuthAndRedirect();
    });
  });

  loadProfile();
});
