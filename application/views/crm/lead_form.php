<?php
$esc=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$csrf=$this->config->item('csrf_protection')?'<input type="hidden" name="'.$esc($this->security->get_csrf_token_name()).'" value="'.$esc($this->security->get_csrf_hash()).'">':'';
$enums=$this->config->item('crm_enums'); $required_map=$this->config->item('crm_required'); $required=isset($required_map[$lead->customer_type])?$required_map[$lead->customer_type]:array();
$details=$lead->details; $existing=$lead->applicant_kind==='existing';
$labels=(array)$this->config->item('crm_enum_labels');
$nice=function($v) use($labels){return isset($labels[$v])?$labels[$v]:ucwords(strtolower(str_replace('_',' ',$v)));};
// An admin option list (config crm_enums) as value => label.
$opts=function($list) use($enums,$nice){$o=array(); foreach($enums[$list] as $v) $o[$v]=$nice($v); return $o;};
$val=function($name) use($details,$lead){
    if($name==='branch_id') return (string)$lead->branch_id;
    return ($details && isset($details->$name) && $details->$name!==null)?(string)$details->$name:'';
};
$star=function($name) use($required,$esc){return isset($required[$name])?' <span class="text-danger">*</span>':'';};
$input=function($name,$label,$type='text',$col='col-md-4') use($val,$esc,$star){
    return '<div class="'.$col.' col-sm-6"><div class="form-group"><label class="form-label">'.$esc($label).$star($name).'</label><input type="'.$type.'" class="form-control" name="'.$name.'" id="'.$name.'" value="'.$esc($val($name)).'"></div></div>';
};
$select=function($name,$label,array $options,$col='col-md-4') use($val,$esc,$star){
    $cur=$val($name); $h='<div class="'.$col.' col-sm-6"><div class="form-group"><label class="form-label">'.$esc($label).$star($name).'</label><select class="form-control" name="'.$name.'" id="'.$name.'"><option value="">Select</option>';
    foreach($options as $v=>$l) $h.='<option value="'.$esc($v).'"'.((string)$v===$cur?' selected':'').'>'.$esc($l).'</option>';
    return $h.'</select></div></div>';
};
// The admin form's phone: country code picker + number, joined by the controller (+260971234567).
$phone_codes=(array)$this->config->item('crm_phone_codes');
$phone_field_codes=(array)$this->config->item('crm_phone_field_codes');
$phone=function($name,$label,$col='col-md-4') use($val,$esc,$star,$phone_codes,$phone_field_codes){
    $phone_codes=$phone_field_codes[$name] ?? $phone_codes;
    $cur=$val($name); $code=$phone_codes[0]; $number=$cur;
    foreach($phone_codes as $c) if($cur!=='' && strpos($cur,$c)===0){$code=$c; $number=substr($cur,strlen($c)); break;}
    $h='<div class="'.$col.' col-sm-6"><div class="form-group"><label class="form-label">'.$esc($label).$star($name).'</label><div class="input-group">'
        .'<select class="form-control" name="'.$name.'__code" style="max-width:110px">';
    foreach($phone_codes as $c) $h.='<option value="'.$esc($c).'"'.($c===$code?' selected':'').'>'.$esc($c).'</option>';
    return $h.'</select><input type="text" class="form-control" name="'.$name.'__number" id="'.$name.'" value="'.$esc($number).'" placeholder="971234567"></div></div></div>';
};
$textarea=function($name,$label,$col='col-md-4') use($val,$esc,$star){
    return '<div class="'.$col.'"><div class="form-group"><label class="form-label">'.$esc($label).$star($name).'</label><textarea class="form-control" rows="3" name="'.$name.'" id="'.$name.'">'.$esc($val($name)).'</textarea></div></div>';
};
$provinces=Crm_leads::PROVINCES;
$branch_options=array(); foreach($branches as $b) $branch_options[$b->id]=$b->BranchName;
$currencies=isset($currencies)?$currencies:array(); $off_takers=isset($off_takers)?$off_takers:array();
$ctx=compact('lead','step','steps','documents','application','branches','products','countries','currencies','off_takers','missing','esc','csrf','enums','required','details','existing','nice','opts','phone','val','star','input','select','textarea','provinces','branch_options');
$has_form=!in_array($step,array('review','documents'),true);
?>
<style>
.form-card{background:#fff;border:1px solid #e9ecef;border-radius:6px;margin-bottom:18px}
.form-card-header{padding:12px 16px;font-weight:600;border-bottom:1px solid #e9ecef}
.form-card-body{padding:16px}
.crm-steps{list-style:none;padding:0;margin:0 0 18px;display:flex;flex-wrap:wrap;gap:6px}
.crm-steps a{display:block;padding:6px 12px;border:1px solid #dee2e6;border-radius:20px;color:#555}
.crm-steps a.active{background:#3f87f5;border-color:#3f87f5;color:#fff}
</style>
<div class="main-content">
<div class="page-header"><h2 class="header-title">Lead <?= $esc($lead->reference) ?></h2>
<div class="header-sub-title"><nav class="breadcrumb breadcrumb-dash"><a href="<?= site_url('Crm_leads') ?>" class="breadcrumb-item">Leads</a><span class="breadcrumb-item active"><?= $esc(ucfirst($lead->customer_type)) ?> lead</span></nav></div></div>
<?php if($lead->status==='sent_back'): ?><div class="alert alert-warning"><strong>Sent back for changes.</strong> <?= $esc($lead->sent_back_reason) ?></div><?php endif; ?>
<?php if($existing): ?><div class="alert alert-info">Already a customer<?= !empty($lead->customer)?': '.$esc(trim(($lead->customer->Firstname ?? '').' '.($lead->customer->Lastname ?? '').($lead->customer->EntityName ?? ''))):'' ?>. Only the loan application is captured here.</div><?php endif; ?>
<ul class="crm-steps">
<?php foreach($steps as $key=>$label): ?><li><a class="<?= $key===$step?'active':'' ?>" href="<?= site_url('Crm_leads/edit/'.(int)$lead->id.'/'.$key) ?>"><?= $esc($label) ?></a></li><?php endforeach; ?>
</ul>
<?php if($has_form): ?>
<form method="post" action="<?= site_url('Crm_leads/edit/'.(int)$lead->id.'/'.$step) ?>" id="leadForm">
<?= $csrf ?>
<?php endif; ?>
<?php
if($step==='review') $this->load->view('crm/partials/review_submit_step',$ctx);
elseif($step==='application') $this->load->view('crm/partials/application_step',$ctx);
elseif($lead->customer_type==='business') $this->load->view('crm/partials/business_steps',$ctx);
else $this->load->view('crm/partials/individual_steps',$ctx);
?>
<?php if($has_form): ?>
<button type="submit" class="btn btn-primary">Save draft</button>
<?php if($step==='application' && $application && $application->status==='draft' && in_array($lead->status,array('draft','sent_back'),true)): ?>
<button type="submit" class="btn btn-outline-danger m-l-10" formaction="<?= site_url('Crm_leads/delete_application/'.(int)$lead->id) ?>" formnovalidate onclick="return confirm('Delete this application?');">Delete this application</button>
<?php endif; ?>
</form>
<?php endif; ?>
<?php if(in_array($step,array('kyc','documents','shareholders','application'),true)) $this->load->view('crm/partials/documents_panel',$ctx); ?>
</div>
