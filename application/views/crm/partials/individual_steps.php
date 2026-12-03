<?php // Individual steps: field names are the live individual_customers / proofofidentity / bank_details columns.
$card=function($icon,$title,$body){return '<div class="form-card"><div class="form-card-header"><i class="fa '.$icon.'"></i> '.$title.'</div><div class="form-card-body">'.$body.'</div></div>';};
$gender=array(); foreach($enums['Gender'] as $v) $gender[$v]=$nice($v);
$idtypes=array(); foreach($enums['IDType'] as $v) $idtypes[$v]=$nice($v);
$country_options=array('Zambia'=>'Zambia'); foreach($countries as $c) $country_options[$c->name]=$c->name;
if($step==='personal'):
    echo $card('fa-user','Personal Information','<div class="row">'
        .$select('Title','Title',array('Mr'=>'Mr','Mrs'=>'Mrs','Miss'=>'Miss','Dr'=>'Dr','Rev'=>'Rev'),'col-md-2')
        .$input('Firstname','First Name','text','col-md-4').$input('Middlename','Middle Name','text','col-md-3').$input('Lastname','Last Name','text','col-md-3')
        .'</div><div class="row">'
        .$select('Gender','Gender',$gender).$select('marital','Marital Status',array('Single'=>'Single','Married'=>'Married','Separated'=>'Separated','Divorced'=>'Divorced','Widowed'=>'Widowed'))
        .$input('DateOfBirth','Date of Birth','date').'</div><div class="row">'
        .$input('EmailAddress','Email Address','email').$input('PhoneNumber','Phone Number (with country code)').'</div>');
elseif($step==='contacts'):
    echo $card('fa-map-marker-alt','Address Information','<div class="row">'
        .$textarea('AddressLine1','Postal Address').$textarea('AddressLine2','Physical Address').$textarea('AddressLine3','Guarantor Address')
        .'</div><div class="row">'
        .$select('Country','Country',$country_options).$select('Province','Province',$provinces).$input('City','City/Town')
        .'</div><div class="row">'
        .$input('district','District').$input('chiefta','Chief/TA').$input('village','Street').$input('plot_number','Plot number').'</div>');
elseif($step==='employment'):
    echo $card('fa-briefcase','Employment & Income','<div class="row">'
        .$input('Profession','Profession','text','col-md-3').$input('SourceOfIncome','Source of Income','text','col-md-3')
        .$input('GrossMonthlyIncome','Monthly Income','number','col-md-3').$select('ResidentialStatus','Residential Status',array('Owned'=>'Owned','Rented'=>'Rented'),'col-md-3')
        .'</div><div class="row">'
        .'<div class="col-md-6"><div class="form-group"><label class="form-label">Branch'.(isset($required['branch_id'])?' <span class="text-danger">*</span>':'').'</label><select class="form-control" name="branch_id" id="branch_id"><option value="">Select Branch</option>'
        .implode('',array_map(function($v,$l) use($esc,$lead){return '<option value="'.$esc($v).'"'.((string)$v===(string)$lead->branch_id?' selected':'').'>'.$esc($l).'</option>';},array_keys($branch_options),$branch_options))
        .'</select></div></div></div>');
elseif($step==='kin'):
    echo $card('fa-user-friends','Next of Kin / Guarantor','<div class="row">'
        .$input('kinFullname','Full Name','text','col-md-4').$input('kinPhonenumber','Phone Number','text','col-md-4').$input('kinEmailaddress','Email Address','email','col-md-4').'</div>');
elseif($step==='bank'):
    $rows=$lead->bank_details ?: array((object)array('account_name'=>'','account_number'=>'','bank_name'=>'','bank_branch'=>''));
    $html='<div id="bank-rows">';
    foreach($rows as $r) $html.='<div class="row bank-row">'
        .'<div class="col-md-3"><div class="form-group"><label class="form-label">Account Name</label><input class="form-control" name="account_name[]" value="'.$esc($r->account_name).'"></div></div>'
        .'<div class="col-md-3"><div class="form-group"><label class="form-label">Account Number</label><input class="form-control" name="account_number[]" value="'.$esc($r->account_number).'"></div></div>'
        .'<div class="col-md-3"><div class="form-group"><label class="form-label">Bank Name</label><input class="form-control" name="bank_name[]" value="'.$esc($r->bank_name).'"></div></div>'
        .'<div class="col-md-3"><div class="form-group"><label class="form-label">Province</label><select class="form-control" name="bank_branch[]"><option value="">Select Province</option>'.implode('',array_map(function($code,$name) use($esc,$r){return '<option value="'.$esc($code).'"'.((string)$code===(string)$r->bank_branch?' selected':'').'>'.$esc($name).'</option>';},array_keys($provinces),$provinces)).'</select></div></div></div>';
    echo $card('fa-university','Bank Details',$html.'</div><button type="button" class="btn btn-sm btn-light" id="add-bank-row">Add bank account</button>'
        .'<script>document.getElementById("add-bank-row").onclick=function(){var c=document.getElementById("bank-rows"),n=c.querySelector(".bank-row").cloneNode(true);n.querySelectorAll("input").forEach(function(i){i.value=""});c.appendChild(n)};</script>');
elseif($step==='kyc'):
    echo $card('fa-id-card','KYC Documents','<div class="row">'
        .$select('IDType','ID Type',$idtypes).$input('IDNumber','ID Number').'</div><div class="row">'
        .$input('IssueDate','Issue Date','date').$input('ExpiryDate','Expiry Date','date').'</div>'
        .'<p class="text-muted">Save these details, then upload the ID front, ID back, photograph and signature below.</p>');
endif;
