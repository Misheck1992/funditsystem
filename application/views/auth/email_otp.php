<?php
defined('BASEPATH') OR exit('No direct script access allowed');
$esc=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$tokens=function()use($pending,$esc){ ?>
<input type="hidden" name="otp_csrf" value="<?= $esc($pending['csrf']) ?>">
<?php if($this->config->item('csrf_protection')): ?><input type="hidden" name="<?= $this->security->get_csrf_token_name() ?>" value="<?= $this->security->get_csrf_hash() ?>"><?php endif; ?>
<?php };
$selected=$pending['channel']??'email';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Verify your sign-in | Fundit</title>
<link rel="stylesheet" href="<?= base_url('admin_assets/css/app.min.css') ?>">
<style>
body{background:#f4f7fc;color:#24354b}.otp-card{max-width:560px;margin:7vh auto;padding:36px;background:#fff;border:1px solid #e3eaf5;border-top:4px solid #0268bc;border-radius:16px;box-shadow:0 12px 35px #18365a0d}
.otp-brand{color:#0268bc;font-size:12px;font-weight:700;letter-spacing:2px;margin-bottom:18px}.otp-card h1{font-size:28px;color:#24354b;margin:0 0 12px}.otp-card p{line-height:1.6}.otp-card label{font-weight:600;font-size:14px;color:#344861}
.otp-card .form-control{height:48px;border:1px solid #dce5f1;border-radius:8px}.otp-card .form-control:focus{border-color:#0268bc;box-shadow:0 0 0 3px #0268bc16}
.otp-card .btn-primary{background:#0268bc;border-color:#0268bc;border-radius:8px;padding:11px 20px}.otp-card .btn-primary:hover{background:#025b9f;border-color:#025b9f}.otp-card .btn-link{color:#0268bc;padding:0;font-size:14px}
.otp-verify{border-top:1px solid #e8edf5;margin-top:24px;padding-top:22px}.otp-code{font-size:25px;letter-spacing:9px;text-align:center}.otp-cancel{margin-top:24px}.otp-card .alert{font-size:14px}
@media(max-width:600px){.otp-card{margin:24px 16px;padding:24px}.otp-card h1{font-size:25px}}
</style></head><body>
<main class="otp-card"><div class="otp-brand">FUNDIT</div><h1>Verify your sign-in</h1>
<p class="text-muted">Choose where to receive your verification code. We use the contact details registered on your staff profile.</p>
<?php if($error=$this->session->flashdata('error')): ?><div class="alert alert-danger" role="alert"><?= $esc($error) ?></div><?php endif; ?>
<form method="post" action="<?= site_url('Auth/otp_resend') ?>"><?php $tokens->call($this); ?>
<label for="channel">Send code by</label><select class="form-control" id="channel" name="channel" required>
<?php foreach($destinations as $channel=>$label): ?><option value="<?= $esc($channel) ?>" <?= $selected===$channel?'selected':'' ?>><?= $esc($label) ?></option><?php endforeach; ?>
</select><button class="btn btn-primary mt-4" type="submit"><?= !empty($pending['code_sent'])?'Send / resend code':'Send code' ?></button></form>
<?php if(!empty($pending['code_sent'])): ?>
<section class="otp-verify"><p class="text-muted">Code sent: <strong><?= $esc($destinations[$selected]??'your registered contact') ?></strong>. Enter the six-digit code below.</p>
<form method="post" action="<?= site_url('Auth/otp_verify') ?>"><?php $tokens->call($this); ?>
<label for="code">Verification code</label><input class="form-control otp-code" type="text" name="code" id="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" minlength="6" required autofocus>
<button class="btn btn-primary btn-block mt-3" type="submit">Verify and sign in</button></form>
<p class="small text-muted mt-3 mb-0">Codes expire in 10 minutes. Wait at least 60 seconds before requesting another code. Never share your code.</p></section>
<?php endif; ?>
<form class="otp-cancel" method="post" action="<?= site_url('Auth/otp_cancel') ?>"><?php $tokens->call($this); ?><button class="btn btn-link" type="submit">Cancel sign-in</button></form>
</main></body></html>
