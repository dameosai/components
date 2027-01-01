<?php
declare(strict_types=1);

/* ============================================================
 * Dameosai Ecosystem - Unified Synchronized Profile UI Component
 * Used across DameosAI, Admin Central, LMS Teacher, and LMS Student.
 * - Shows DB profile_image or First+Last initials circle
 * - Displays all users-table fields + read-only Role (never editable)
 * - Locks all inputs & hides avatar upload until "Edit Profile" is clicked
 * - Built-in country dial dropdown powered by dameos_get_countries()
 * ============================================================ */

if (!function_exists('dameos_split_phone_for_profile')) {
    /**
     * Splits a stored E.164 phone (e.g. +923001234567) into ['dial' => '+92', 'local' => '3001234567', 'iso' => 'PK'].
     * @return array{dial: string, local: string, iso: string}
     */
    function dameos_split_phone_for_profile(string $phone, string $fallbackIso = 'PK'): array
    {
        $countries = function_exists('dameos_get_countries') ? dameos_get_countries() : [];
        $clean     = (string) preg_replace('/[\s().-]+/', '', trim($phone));
        $digits    = (string) preg_replace('/\D+/', '', $clean);

        $defaultDial = '+92';
        $defaultIso  = strtoupper(trim($fallbackIso)) ?: 'PK';
        foreach ($countries as $c) {
            if (strtoupper((string) ($c['iso'] ?? '')) === $defaultIso) {
                $defaultDial = (string) ($c['dial'] ?? '+92');
                break;
            }
        }

        if ($digits === '') {
            return ['dial' => $defaultDial, 'local' => '', 'iso' => $defaultIso];
        }

        // Longest dial-code match first so +971 beats +9, +1-868 beats +1, etc.
        $sorted = $countries;
        usort($sorted, static function (array $a, array $b): int {
            $da = strlen((string) preg_replace('/\D+/', '', (string) ($a['dial'] ?? '')));
            $db = strlen((string) preg_replace('/\D+/', '', (string) ($b['dial'] ?? '')));
            return $db <=> $da;
        });

        foreach ($sorted as $c) {
            $dialDigits = (string) preg_replace('/\D+/', '', (string) ($c['dial'] ?? ''));
            if ($dialDigits !== '' && str_starts_with($digits, $dialDigits) && strlen($digits) > strlen($dialDigits)) {
                return [
                    'dial'  => (string) $c['dial'],
                    'local' => substr($digits, strlen($dialDigits)),
                    'iso'   => (string) $c['iso'],
                ];
            }
        }

        return ['dial' => $defaultDial, 'local' => $digits, 'iso' => $defaultIso];
    }
}

if (!function_exists('dameos_render_profile_card')) {
    /**
     * Renders the unified synchronized profile card (Avatar + Personal Details + Edit Mode).
     *
     * @param array<string, mixed> $user
     * @param array{
     *   csrf_token?: string,
     *   csrf_name?: string,
     *   action?: string,
     *   show_bio?: bool,
     *   bio_value?: string,
     *   role_label?: string,
     *   eyebrow?: string,
     *   heading?: string,
     *   subtitle?: string,
     *   error_message?: string,
     *   success_message?: string
     * } $opts
     */
    function dameos_render_profile_card(array $user, array $opts = []): string
    {
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $csrfToken   = (string) ($opts['csrf_token'] ?? '');
        $csrfName    = (string) ($opts['csrf_name'] ?? 'csrf_token');
        $action      = (string) ($opts['action'] ?? '');
        $showBio     = !empty($opts['show_bio']);
        $bioVal      = (string) ($opts['bio_value'] ?? ($user['bio'] ?? ''));
        $eyebrow     = (string) ($opts['eyebrow'] ?? 'Account Profile');
        $heading     = (string) ($opts['heading'] ?? 'Personal Information');
        $subtitle    = (string) ($opts['subtitle'] ?? 'Your profile details and photo are synchronized across all Dameosai portals.');
        $errorMsg    = trim((string) ($opts['error_message'] ?? ''));
        $successMsg  = trim((string) ($opts['success_message'] ?? ''));

        $firstName   = trim((string) ($user['first_name'] ?? ''));
        $lastName    = trim((string) ($user['last_name'] ?? ''));
        $fullName    = trim((string) ($user['name'] ?? trim($firstName . ' ' . $lastName)));
        if ($fullName === '') {
            $fullName = (string) ($user['username'] ?? 'User');
        }
        $username    = trim((string) ($user['username'] ?? ''));
        $email       = trim((string) ($user['email'] ?? ''));
        $phone       = trim((string) ($user['phone'] ?? ''));
        $companyName = trim((string) ($user['company_name'] ?? ''));
        $roleRaw     = trim((string) ($opts['role_label'] ?? ($user['role'] ?? 'user')));
        $roleDisplay = ucwords(str_replace(['-', '_'], ' ', strtolower($roleRaw)));
        $countryIso  = strtoupper(trim((string) ($user['country_code'] ?? 'PK')));
        $memberSince = !empty($user['created_at']) ? date('M Y', strtotime((string) $user['created_at'])) : '';

        $phoneParts = dameos_split_phone_for_profile($phone, $countryIso);
        $countries  = function_exists('dameos_get_countries') ? dameos_get_countries() : [
            ['iso' => 'PK', 'dial' => '+92', 'name' => 'Pakistan'],
            ['iso' => 'US', 'dial' => '+1', 'name' => 'United States'],
            ['iso' => 'GB', 'dial' => '+44', 'name' => 'United Kingdom'],
        ];

        $avatarUrl = function_exists('dameos_user_avatar_url') ? dameos_user_avatar_url($user) : '';
        $initials  = function_exists('dameos_user_initials') ? dameos_user_initials($user) : 'U';

        ob_start();
        ?>
<style>
.dprof-root{--dp-primary:#0066ff;--dp-primary-dark:#0052cc;--dp-border:#e2e8f0;--dp-bg:#ffffff;--dp-muted:#64748b;--dp-text:#0f172a;--dp-soft:#f8fafc;font-family:'Inter','Roboto Slab',system-ui,sans-serif;color:var(--dp-text)}
.dprof-root *{box-sizing:border-box}
.dprof-alert{display:flex;align-items:center;gap:10px;padding:13px 16px;border-radius:14px;font-size:13px;font-weight:500;margin-bottom:20px;border:1px solid}
.dprof-alert-error{background:#fef2f2;border-color:#fecaca;color:#991b1b}
.dprof-alert-success{background:#f0fdf4;border-color:#bbf7d0;color:#166534}
.dprof-header{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px;padding:24px 28px;background:linear-gradient(125deg,#eff6ff 0%,#ffffff 72%);border:1px solid #dbe7f7;border-radius:20px;margin-bottom:24px}
.dprof-eyebrow{display:inline-block;padding:4px 12px;border-radius:999px;background:rgba(0,102,255,0.08);border:1px solid rgba(0,102,255,0.2);color:var(--dp-primary);font-size:10px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;margin-bottom:8px}
.dprof-title{margin:0;font-size:22px;font-weight:800;letter-spacing:-0.02em;color:var(--dp-text);line-height:1.25}
.dprof-sub{margin:4px 0 0;font-size:13px;color:var(--dp-muted)}
.dprof-grid{display:grid;grid-template-columns:300px minmax(0,1fr);gap:24px;align-items:start}
@media (max-width:900px){.dprof-grid{grid-template-columns:1fr}}
.dprof-card{background:var(--dp-bg);border:1px solid var(--dp-border);border-radius:20px;padding:26px;box-shadow:0 4px 20px rgba(15,23,42,0.04)}
.dprof-avatar-card{text-align:center}
.dprof-avatar-ring{position:relative;width:124px;height:124px;margin:0 auto 16px;border-radius:9999px;padding:4px;background:linear-gradient(135deg,#0066ff,#60a5fa);box-shadow:0 12px 28px -8px rgba(0,102,255,0.32)}
.dprof-avatar-inner{width:100%;height:100%;border-radius:9999px;overflow:hidden;background:linear-gradient(135deg,#0066ff,#2563eb);display:flex;align-items:center;justify-content:center;color:#ffffff;font-size:40px;font-weight:800;letter-spacing:0.04em;border:3px solid #ffffff}
.dprof-avatar-inner img{width:100%;height:100%;object-fit:cover;display:block}
.dprof-name{margin:0;font-size:18px;font-weight:800;color:var(--dp-text)}
.dprof-username{margin:4px 0 10px;font-size:13px;color:var(--dp-muted);font-family:ui-monospace,SFMono-Regular,Menlo,monospace}
.dprof-role-pill{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;background:#eff6ff;color:#0066ff;border:1px solid #bfdbfe;font-size:11px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase}
.dprof-meta-list{margin:18px 0 0;padding:16px 0 0;border-top:1px solid #f1f5f9;text-align:left;display:flex;flex-direction:column;gap:10px;font-size:12px}
.dprof-meta-row{display:flex;justify-content:space-between;gap:10px;color:var(--dp-muted)}
.dprof-meta-row strong{color:var(--dp-text);font-weight:600;text-align:right;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.dprof-upload-box{margin-top:18px;padding-top:18px;border-top:1px solid #f1f5f9}
.dprof-upload-box[hidden]{display:none !important}
.dprof-upload-label{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:10px 14px;border-radius:12px;background:#eff6ff;border:1px dashed #60a5fa;color:#0066ff;font-size:12px;font-weight:700;cursor:pointer;transition:background 0.15s ease,border-color 0.15s ease}
.dprof-upload-label:hover{background:#dbeafe;border-color:#0066ff}
.dprof-upload-hint{margin:8px 0 0;font-size:11px;color:#94a3b8}
.dprof-upload-now-btn{margin-top:10px;width:100%}
.dprof-upload-now-btn[hidden]{display:none !important}
.dprof-section-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-bottom:14px;margin-bottom:20px;border-bottom:1px solid #f1f5f9}
.dprof-section-title{margin:0;font-size:16px;font-weight:700;color:var(--dp-text)}
.dprof-status-chip{font-size:11px;font-weight:600;padding:4px 10px;border-radius:999px;background:#f1f5f9;color:#475569}
.dprof-status-chip.is-editing{background:#fef3c7;color:#92400e}
.dprof-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
@media (max-width:640px){.dprof-fields{grid-template-columns:1fr}}
.dprof-field{display:flex;flex-direction:column;gap:6px}
.dprof-field.dprof-full{grid-column:1 / -1}
.dprof-label{font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#64748b;display:flex;align-items:center;justify-content:space-between;gap:8px}
.dprof-lock-tag{font-size:10px;font-weight:600;color:#94a3b8;text-transform:none;letter-spacing:0}
.dprof-input,.dprof-select,.dprof-textarea{width:100%;padding:11px 14px;border-radius:12px;border:1px solid var(--dp-border);background:#ffffff;color:var(--dp-text);font-size:14px;font-family:inherit;outline:none;transition:border-color 0.15s ease,box-shadow 0.15s ease,background-color 0.15s ease}
.dprof-input:focus,.dprof-select:focus,.dprof-textarea:focus{border-color:var(--dp-primary);box-shadow:0 0 0 3px rgba(0,102,255,0.12)}
.dprof-input[readonly],.dprof-select:disabled,.dprof-textarea[readonly]{background:#f8fafc;color:#475569;cursor:not-allowed;border-color:#e2e8f0}
.dprof-input.dprof-role-locked{background:#f1f5f9 !important;color:#334155 !important;font-weight:600;cursor:not-allowed !important}
.dprof-phone-row{display:flex;gap:8px;align-items:stretch}
.dprof-select.dprof-dial{width:142px;flex-shrink:0;padding-inline:10px;font-size:13px}
.dprof-textarea{min-height:92px;resize:vertical}
.dprof-actions{display:flex;align-items:center;justify-content:flex-end;gap:10px;margin-top:24px;padding-top:18px;border-top:1px solid #f1f5f9}
.dprof-actions[hidden]{display:none !important}
.dprof-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 20px;border-radius:12px;font-size:13px;font-weight:600;cursor:pointer;border:1px solid transparent;transition:all 0.15s ease}
.dprof-btn-primary{background:var(--dp-primary);color:#ffffff;box-shadow:0 6px 16px -4px rgba(0,102,255,0.35)}
.dprof-btn-primary:hover{background:var(--dp-primary-dark)}
.dprof-btn-secondary{background:#ffffff;color:#475569;border-color:#cbd5e1}
.dprof-btn-secondary:hover{background:#f8fafc;color:#0f172a}
.dprof-btn[hidden]{display:none !important}
</style>

<div class="dprof-root" id="dameos-profile-root">
    <?php if ($errorMsg !== ''): ?>
        <div class="dprof-alert dprof-alert-error" role="alert"><?php echo $esc($errorMsg); ?></div>
    <?php endif; ?>
    <?php if ($successMsg !== ''): ?>
        <div class="dprof-alert dprof-alert-success" role="status"><?php echo $esc($successMsg); ?></div>
    <?php endif; ?>

    <div class="dprof-header">
        <div>
            <span class="dprof-eyebrow"><?php echo $esc($eyebrow); ?></span>
            <h1 class="dprof-title"><?php echo $esc($heading); ?></h1>
            <p class="dprof-sub"><?php echo $esc($subtitle); ?></p>
        </div>
        <button type="button" id="dprof-edit-btn" class="dprof-btn dprof-btn-primary">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg>
            Edit Profile
        </button>
    </div>

    <form id="dprof-form" method="POST" action="<?php echo $esc($action); ?>" enctype="multipart/form-data" class="dprof-grid">
        <input type="hidden" name="<?php echo $esc($csrfName); ?>" value="<?php echo $esc($csrfToken); ?>">
        <input type="hidden" name="update_bio" value="1">
        <input type="hidden" name="action" value="profile">
        <input type="hidden" id="dprof-upload-only" name="upload_avatar" value="">

        <!-- Left Card: Synchronized Avatar + Summary + Upload (visible only in Edit mode) -->
        <aside class="dprof-card dprof-avatar-card">
            <div class="dprof-avatar-ring">
                <div class="dprof-avatar-inner" id="dprof-avatar-box">
                    <?php if ($avatarUrl !== ''): ?>
                        <img id="dprof-avatar-img" src="<?php echo $esc($avatarUrl); ?>" alt="<?php echo $esc($fullName); ?>" onerror="this.style.display='none';document.getElementById('dprof-avatar-initials').style.display='flex';">
                        <span id="dprof-avatar-initials" style="display:none;width:100%;height:100%;align-items:center;justify-content:center;"><?php echo $esc($initials); ?></span>
                    <?php else: ?>
                        <img id="dprof-avatar-img" src="" alt="<?php echo $esc($fullName); ?>" style="display:none;">
                        <span id="dprof-avatar-initials" style="display:flex;width:100%;height:100%;align-items:center;justify-content:center;"><?php echo $esc($initials); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <h2 class="dprof-name"><?php echo $esc($fullName); ?></h2>
            <p class="dprof-username"><?php echo $username !== '' ? '@' . $esc($username) : $esc($email); ?></p>
            <span class="dprof-role-pill"><?php echo $esc($roleDisplay); ?></span>

            <div class="dprof-upload-box" id="dprof-upload-box" hidden>
                <label class="dprof-upload-label" for="dprof-avatar-file">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    <span id="dprof-upload-label-text">Change Profile Photo</span>
                </label>
                <input type="file" id="dprof-avatar-file" name="avatar_image" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none" disabled>
                <button type="submit" id="dprof-upload-now-btn" class="dprof-btn dprof-btn-primary dprof-upload-now-btn" formnovalidate hidden>Upload Photo Now</button>
                <p class="dprof-upload-hint" id="dprof-upload-hint">JPG, PNG, WEBP, or GIF · Max 5MB</p>
            </div>

            <div class="dprof-meta-list">
                <div class="dprof-meta-row">
                    <span>Account ID</span>
                    <strong><?php echo $esc((string) ($user['id'] ?? '—')); ?></strong>
                </div>
                <div class="dprof-meta-row">
                    <span>Role</span>
                    <strong><?php echo $esc($roleDisplay); ?></strong>
                </div>
                <?php if ($memberSince !== ''): ?>
                <div class="dprof-meta-row">
                    <span>Member Since</span>
                    <strong><?php echo $esc($memberSince); ?></strong>
                </div>
                <?php endif; ?>
            </div>
        </aside>

        <!-- Right Card: Synchronized User Details -->
        <section class="dprof-card">
            <div class="dprof-section-head">
                <h3 class="dprof-section-title">Profile Details</h3>
                <span class="dprof-status-chip" id="dprof-mode-chip">View Only</span>
            </div>

            <div class="dprof-fields">
                <div class="dprof-field">
                    <label class="dprof-label" for="dprof-first-name">First Name</label>
                    <input type="text" id="dprof-first-name" name="first_name" class="dprof-input" value="<?php echo $esc($firstName); ?>" placeholder="First name" required readonly data-dprof-editable>
                </div>

                <div class="dprof-field">
                    <label class="dprof-label" for="dprof-last-name">Last Name</label>
                    <input type="text" id="dprof-last-name" name="last_name" class="dprof-input" value="<?php echo $esc($lastName); ?>" placeholder="Last name" required readonly data-dprof-editable>
                </div>

                <div class="dprof-field">
                    <label class="dprof-label" for="dprof-username">Username</label>
                    <input type="text" id="dprof-username" name="username" class="dprof-input" value="<?php echo $esc($username); ?>" placeholder="username" required readonly data-dprof-editable>
                </div>

                <div class="dprof-field">
                    <label class="dprof-label" for="dprof-email">Email Address</label>
                    <input type="email" id="dprof-email" name="email" class="dprof-input" value="<?php echo $esc($email); ?>" placeholder="you@example.com" required readonly data-dprof-editable>
                </div>

                <div class="dprof-field">
                    <label class="dprof-label" for="dprof-phone-local">Mobile Number</label>
                    <div class="dprof-phone-row">
                        <select id="dprof-country-code" name="country_code" class="dprof-select dprof-dial" disabled data-dprof-select aria-label="Country code">
                            <?php foreach ($countries as $c):
                                $cDial = (string) ($c['dial'] ?? '');
                                $cIso  = (string) ($c['iso'] ?? '');
                                $cName = (string) ($c['name'] ?? $cIso);
                                $sel   = ($cIso === $phoneParts['iso']) || ($cIso === '' && $cDial === $phoneParts['dial']);
                            ?>
                                <option value="<?php echo $esc($cDial); ?>" <?php echo $sel ? 'selected' : ''; ?>>
                                    <?php echo $esc($cIso . ' ' . $cDial . ' (' . $cName . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="tel" id="dprof-phone-local" name="phone_local" class="dprof-input" inputmode="numeric" value="<?php echo $esc($phoneParts['local']); ?>" placeholder="3001234567" readonly data-dprof-editable>
                    </div>
                </div>

                <div class="dprof-field">
                    <label class="dprof-label" for="dprof-company">Company Name</label>
                    <input type="text" id="dprof-company" name="company_name" class="dprof-input" value="<?php echo $esc($companyName); ?>" placeholder="Your company or organization" readonly data-dprof-editable>
                </div>

                <div class="dprof-field <?php echo $showBio ? '' : 'dprof-full'; ?>">
                    <label class="dprof-label" for="dprof-role">
                        <span>Role</span>
                        <span class="dprof-lock-tag">Read-only</span>
                    </label>
                    <input type="text" id="dprof-role" class="dprof-input dprof-role-locked" value="<?php echo $esc($roleDisplay); ?>" readonly disabled aria-readonly="true">
                </div>

                <?php if ($showBio): ?>
                <div class="dprof-field dprof-full">
                    <label class="dprof-label" for="dprof-bio">Bio</label>
                    <textarea id="dprof-bio" name="bio" class="dprof-textarea" placeholder="Tell students or colleagues about yourself..." readonly data-dprof-editable><?php echo $esc($bioVal); ?></textarea>
                </div>
                <?php endif; ?>
            </div>

            <div class="dprof-actions" id="dprof-actions" hidden>
                <button type="button" id="dprof-cancel-btn" class="dprof-btn dprof-btn-secondary">Cancel</button>
                <button type="submit" id="dprof-save-btn" class="dprof-btn dprof-btn-primary">Save Changes</button>
            </div>
        </section>
    </form>
</div>

<script>
(function () {
    const form = document.getElementById('dprof-form');
    if (!form) return;

    const editBtn = document.getElementById('dprof-edit-btn');
    const cancelBtn = document.getElementById('dprof-cancel-btn');
    const saveBtn = document.getElementById('dprof-save-btn');
    const actionsBar = document.getElementById('dprof-actions');
    const uploadBox = document.getElementById('dprof-upload-box');
    const fileInput = document.getElementById('dprof-avatar-file');
    const uploadLabelText = document.getElementById('dprof-upload-label-text');
    const uploadNowBtn = document.getElementById('dprof-upload-now-btn');
    const uploadOnlyInput = document.getElementById('dprof-upload-only');
    const uploadHint = document.getElementById('dprof-upload-hint');
    const modeChip = document.getElementById('dprof-mode-chip');
    const avatarImg = document.getElementById('dprof-avatar-img');
    const avatarInit = document.getElementById('dprof-avatar-initials');
    const phoneLocal = document.getElementById('dprof-phone-local');

    const editableInputs = Array.from(form.querySelectorAll('[data-dprof-editable]'));
    const editableSelects = Array.from(form.querySelectorAll('[data-dprof-select]'));

    const originals = new Map();
    editableInputs.forEach((el) => originals.set(el, el.value));
    editableSelects.forEach((el) => originals.set(el, el.value));
    const origImgSrc = avatarImg ? avatarImg.getAttribute('src') || '' : '';
    const origImgVisible = avatarImg ? avatarImg.style.display !== 'none' && origImgSrc !== '' : false;

    const setEditMode = (editing) => {
        editableInputs.forEach((el) => {
            if (editing) el.removeAttribute('readonly');
            else el.setAttribute('readonly', 'readonly');
        });
        editableSelects.forEach((el) => {
            el.disabled = !editing;
        });
        if (fileInput) fileInput.disabled = !editing;
        if (uploadBox) uploadBox.hidden = !editing;
        if (!editing && uploadNowBtn) uploadNowBtn.hidden = true;
        if (!editing && uploadOnlyInput) uploadOnlyInput.value = '';
        if (actionsBar) actionsBar.hidden = !editing;
        if (editBtn) editBtn.hidden = editing;
        if (modeChip) {
            modeChip.textContent = editing ? 'Editing' : 'View Only';
            modeChip.classList.toggle('is-editing', editing);
        }
    };

    editBtn?.addEventListener('click', () => {
        setEditMode(true);
        editableInputs[0]?.focus();
    });

    cancelBtn?.addEventListener('click', () => {
        editableInputs.forEach((el) => { el.value = originals.get(el) ?? ''; });
        editableSelects.forEach((el) => { el.value = originals.get(el) ?? ''; });
        if (fileInput) fileInput.value = '';
        if (uploadLabelText) uploadLabelText.textContent = 'Change Profile Photo';
        if (uploadHint) uploadHint.textContent = 'JPG, PNG, WEBP, or GIF · Max 5MB';
        if (uploadNowBtn) uploadNowBtn.hidden = true;
        if (uploadOnlyInput) uploadOnlyInput.value = '';
        if (avatarImg && avatarInit) {
            if (origImgVisible) {
                avatarImg.src = origImgSrc;
                avatarImg.style.display = 'block';
                avatarInit.style.display = 'none';
            } else {
                avatarImg.src = '';
                avatarImg.style.display = 'none';
                avatarInit.style.display = 'flex';
            }
        }
        setEditMode(false);
    });

    phoneLocal?.addEventListener('input', () => {
        phoneLocal.value = phoneLocal.value.replace(/\D+/g, '').slice(0, 15);
    });

    // Compress oversized images (> 1.4MB) on client canvas so shared-host PHP upload limits never reject phone photos
    const compressImageIfNeeded = (file, done) => {
        if (!file || file.size <= 1400000 || file.type === 'image/gif' || typeof DataTransfer === 'undefined') {
            done(file);
            return;
        }
        const reader = new FileReader();
        reader.onload = (ev) => {
            const img = new Image();
            img.onload = () => {
                try {
                    const maxDim = 900;
                    let w = img.naturalWidth || img.width;
                    let h = img.naturalHeight || img.height;
                    if (w > maxDim || h > maxDim) {
                        const scale = Math.min(maxDim / w, maxDim / h);
                        w = Math.max(1, Math.round(w * scale));
                        h = Math.max(1, Math.round(h * scale));
                    }
                    const canvas = document.createElement('canvas');
                    canvas.width = w;
                    canvas.height = h;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) { done(file); return; }
                    ctx.drawImage(img, 0, 0, w, h);
                    canvas.toBlob((blob) => {
                        if (!blob || blob.size >= file.size) { done(file); return; }
                        const base = (file.name || 'avatar').replace(/\.[^.]+$/, '');
                        const compressed = new File([blob], base + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
                        const dt = new DataTransfer();
                        dt.items.add(compressed);
                        fileInput.files = dt.files;
                        done(compressed);
                    }, 'image/jpeg', 0.88);
                } catch (_) {
                    done(file);
                }
            };
            img.onerror = () => done(file);
            img.src = ev.target && typeof ev.target.result === 'string' ? ev.target.result : '';
        };
        reader.onerror = () => done(file);
        reader.readAsDataURL(file);
    };

    fileInput?.addEventListener('change', () => {
        const f = fileInput.files && fileInput.files[0];
        if (!f) {
            if (uploadNowBtn) uploadNowBtn.hidden = true;
            return;
        }
        if (uploadLabelText) uploadLabelText.textContent = f.name.length > 24 ? f.name.slice(0, 21) + '...' : f.name;
        if (uploadHint) uploadHint.textContent = 'Ready to upload — click "Upload Photo Now" or "Save Changes".';
        if (uploadNowBtn) uploadNowBtn.hidden = false;

        const reader = new FileReader();
        reader.onload = (ev) => {
            if (avatarImg && avatarInit && ev.target && typeof ev.target.result === 'string') {
                avatarImg.src = ev.target.result;
                avatarImg.style.display = 'block';
                avatarInit.style.display = 'none';
            }
        };
        reader.readAsDataURL(f);

        compressImageIfNeeded(f, () => {});
    });

    uploadNowBtn?.addEventListener('click', () => {
        if (uploadOnlyInput) uploadOnlyInput.value = '1';
    });

    saveBtn?.addEventListener('click', () => {
        if (uploadOnlyInput) uploadOnlyInput.value = '';
    });

    form.addEventListener('submit', () => {
        if (fileInput) fileInput.disabled = false;
        setTimeout(() => {
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving...';
            }
            if (uploadNowBtn && !uploadNowBtn.hidden) {
                uploadNowBtn.disabled = true;
                uploadNowBtn.textContent = 'Uploading...';
            }
        }, 0);
    });
})();
</script>
        <?php
        return (string) ob_get_clean();
    }
}
