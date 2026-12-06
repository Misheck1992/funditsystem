<?php // Loan application: fields are the crm_loan_applications columns.
$app=$application;
$a=function($k) use($app){return ($app && isset($app->$k) && $app->$k!==null)?(string)$app->$k:'';};
$req_app=$this->config->item('crm_required')['application'];
$field=function($name,$label,$type='text',$col='col-md-4') use($a,$esc,$req_app){
    return '<div class="'.$col.' col-sm-6"><div class="form-group"><label class="form-label">'.$esc($label).(isset($req_app[$name])?' <span class="text-danger">*</span>':'').'</label><input type="'.$type.'" '.($type==='number'?'step="any" ':'').'class="form-control" name="'.$name.'" value="'.$esc($a($name)).'"></div></div>';
};
$choose=function($name,$label,array $options,$col='col-md-4') use($a,$esc,$req_app){
    $h='<div class="'.$col.' col-sm-6"><div class="form-group"><label class="form-label">'.$esc($label).(isset($req_app[$name])?' <span class="text-danger">*</span>':'').'</label><select class="form-control" name="'.$name.'"><option value="">Select</option>';
    foreach($options as $v=>$l) $h.='<option value="'.$esc($v).'"'.((string)$v===$a($name)?' selected':'').'>'.$esc($l).'</option>';
    return $h.'</select></div></div>';
};
$currency_options=array(); foreach($currencies as $c) $currency_options[$c->currency_id]=$c->currency_code;
// As the admin loan form: "Name - Registration number".
$off_taker_options=array(); foreach($off_takers as $o) $off_taker_options[$o->id]=$o->EntityName.' - '.$o->RegistrationNumber;
$ot_lead=$app && !empty($app->off_taker_lead_id) ? $this->db->select('l.id, l.reference, l.status, b.EntityName')->from('crm_leads l')->join('crm_lead_businesses b','b.lead_id = l.id','left')->where('l.id',(int)$app->off_taker_lead_id)->get()->row() : null;
$area=function($name,$label) use($a,$esc){return '<div class="col-md-6"><div class="form-group"><label class="form-label">'.$esc($label).'</label><textarea class="form-control" rows="3" name="'.$name.'">'.$esc($a($name)).'</textarea></div></div>';};
?>
<?php if(count($lead->applications)>1 || ($lead->applications && !$app)): ?><p>Applications on this lead:
<?php foreach($lead->applications as $x): ?><a class="badge <?= $app && (int)$app->id===(int)$x->id?'badge-primary':'badge-light' ?>" href="<?= site_url('Crm_leads/edit/'.(int)$lead->id.'/application?app='.(int)$x->id) ?>"><?= $esc($x->reference) ?> (<?= $esc($x->status) ?>)</a> <?php endforeach; ?>
<a class="badge badge-light" href="<?= site_url('Crm_leads/edit/'.(int)$lead->id.'/application?app=0') ?>">+ New</a></p><?php endif; ?>
<?php if($app && !in_array($app->status,array('draft','sent_back'),true)): ?><div class="alert alert-info">This application is <?= $esc($app->status) ?> and can no longer be edited.</div><?php endif; ?>
<input type="hidden" name="application_id" value="<?= $app?(int)$app->id:'' ?>">
<?php // As the admin's loan form (loan/loan_application.php): its order and labels, Off-Taker Corporate on business loans only. ?>
<div class="form-card"><div class="form-card-header"><i class="fa fa-money-bill"></i> Loan application <?= $app?$esc($app->reference):'' ?></div><div class="form-card-body"><div class="row">
<?= $field('amount','Loan Amount','number') ?><?= $choose('currency','Currency',$currency_options) ?>
<div class="col-md-4 col-sm-6"><div class="form-group"><label class="form-label">Loan Product <span class="text-danger">*</span></label><select class="form-control" name="loan_product_id"><option value="">Select</option>
<?php foreach($products as $p): ?><option value="<?= (int)$p->loan_product_id ?>" <?= $a('loan_product_id')===(string)$p->loan_product_id?'selected':'' ?>><?= $esc($p->product_name) ?></option><?php endforeach; ?></select></div></div>
<?= $field('months','Term (Months)','number') ?><?= $field('interest','Interest Rate (%)','number') ?><?= $field('processing_fee','Processing Fee (%)','number') ?>
<?= $field('loan_date','Start Date','date') ?><?= $lead->customer_type==='business'?$choose('off_taker','Off-Taker Corporate',$off_taker_options):'' ?>
</div><?php if($ot_lead): ?><div class="alert alert-warning">Off-taker being registered with this loan: <a href="<?= site_url('Crm_leads/edit/'.(int)$ot_lead->id) ?>"><?= $esc($ot_lead->reference) ?> <?= $esc($ot_lead->EntityName) ?></a> (<?= $esc(str_replace('_',' ',$ot_lead->status)) ?>). Approve it before this loan; the loan then takes it as its off-taker. Choosing an off-taker above replaces it.</div><?php endif; ?><div class="row"><?= $choose('crb_search','CRB Search',$opts('yes_no')) ?><?= $choose('pacra_search','PACRA Search',$opts('yes_no')) ?><?= $choose('previous_facilities','Previous Facilities',$opts('yes_no')) ?>
</div><div class="row"><?= $area('narration','Narration') ?><?= $area('past_loans_comment','Past loans comment') ?><?= $area('security_notes','Security notes') ?>
<?= $area('bank_statement_notes','Bank statement notes') ?><?= $area('about_transaction','About the transaction') ?><?= $area('risk_analysis','Risk analysis') ?></div></div></div>
<div class="form-card"><div class="form-card-header"><i class="fa fa-list"></i> Bank statement summary</div><div class="form-card-body"><div id="statement-rows">
<?php $stmts=($app && !empty($app->statements))?$app->statements:array((object)array('month'=>'','year'=>'','credit'=>'','debit'=>''));
foreach($stmts as $s): ?><div class="row statement-row">
<div class="col-md-3"><select class="form-control" name="month[]"><option value="">Month</option><?php foreach($enums['month'] as $mo): ?><option value="<?= $esc($mo) ?>" <?= (string)$s->month===$mo?'selected':'' ?>><?= $esc($mo) ?></option><?php endforeach; ?></select></div>
<div class="col-md-3"><select class="form-control" name="year[]"><option value="">Year</option><?php for($yr=(int)date('Y'); $yr>(int)date('Y')-10; $yr--): ?><option value="<?= $yr ?>" <?= (string)$s->year===(string)$yr?'selected':'' ?>><?= $yr ?></option><?php endfor; ?></select></div>
<div class="col-md-3"><input type="number" step="any" class="form-control" name="credit[]" placeholder="Credit" value="<?= $esc($s->credit) ?>"></div>
<div class="col-md-3"><input type="number" step="any" class="form-control" name="debit[]" placeholder="Debit" value="<?= $esc($s->debit) ?>"></div></div>
<?php endforeach; ?></div><button type="button" class="btn btn-sm btn-light m-t-10" id="add-statement-row">Add month</button></div></div>
<script>document.getElementById("add-statement-row").onclick=function(){var c=document.getElementById("statement-rows"),n=c.querySelector(".statement-row").cloneNode(true);n.querySelectorAll("input,select").forEach(function(i){i.value=""});c.appendChild(n)};</script>
