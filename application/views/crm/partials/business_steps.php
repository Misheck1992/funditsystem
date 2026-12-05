<?php // Business steps: field names are the live corporate_customers / shareholders columns.
$card=function($icon,$title,$body){return '<div class="form-card"><div class="form-card-header"><i class="fa '.$icon.'"></i> '.$title.'</div><div class="form-card-body">'.$body.'</div></div>';};
$entity_types=$opts('entity_type'); $categories=$opts('category');
$nature=$opts('nature_of_business'); $industry=$opts('industry_sector');
// The business Country column holds the two-letter code (geo_countries.id); a shareholder's nationality the numeric code.
$country_options=array(); foreach($countries as $c) $country_options[$c->id]=$c->name;
$nationality_options=array(); foreach($countries as $c) $nationality_options[$c->code]=$c->name;
$row_select=function($name,array $options,$cur) use($esc){$h='<select class="form-control" name="'.$name.'[]"><option value="">Select</option>'; foreach($options as $v=>$l) $h.='<option value="'.$esc($v).'"'.((string)$v===(string)$cur?' selected':'').'>'.$esc($l).'</option>'; return $h.'</select>';};
if($step==='entity'):
    echo $card('fa-building','Corporate Customer Information','<div class="row">'
        .$input('EntityName','Entity Name','text','col-md-6').$select('entity_type','Entity Type',$entity_types,'col-md-6')
        .$select('category','Category',$categories,'col-md-6').$input('DateOfIncorporation','Date of Incorporation','date','col-md-6')
        .$input('RegistrationNumber','Registration Number','text','col-md-6').$input('TaxIdentificationNumber','Tax Identification Number','text','col-md-6')
        .$select('nature_of_business','Nature of business',$nature,'col-md-6').$select('industry_sector','Industry sector',$industry,'col-md-6')
        .$select('Country','Country',$country_options,'col-md-6')
        .'<div class="col-md-6"><div class="form-group"><label class="form-label">Branch'.(isset($required['branch_id'])?' <span class="text-danger">*</span>':'').'</label><select class="form-control" name="branch_id" id="branch_id"><option value="">Select Branch</option>'
        .implode('',array_map(function($v,$l) use($esc,$lead){return '<option value="'.$esc($v).'"'.((string)$v===(string)$lead->branch_id?' selected':'').'>'.$esc($l).'</option>';},array_keys($branch_options),$branch_options))
        .'</select></div></div></div>');
elseif($step==='address'):
    echo $card('fa-map-marker-alt','Address & contacts','<div class="row">'
        .$input('street','Street','text','col-md-6').$input('city_town','City / Town','text','col-md-6')
        .$select('province','Province',$provinces,'col-md-6').$input('postal_code','Postal Code','text','col-md-6')
        .$input('contact_email','Contact Email','email','col-md-6').$phone('phone_number','Phone Number','col-md-6')
        .$input('website','Website','text','col-md-6').$input('financial_year_end','Financial year end','date','col-md-6')
        .$input('casual_employees','Casual employees','number','col-md-6').$input('permanent_employees','Permanent employees','number','col-md-6')
        .$textarea('key_management_info','Key management information','col-md-6').$textarea('business_info','Business information','col-md-6').'</div>');
elseif($step==='shareholders'):
    $blank=(object)array('title'=>'','first_name'=>'','last_name'=>'','gender'=>'','nationality'=>'','phone_number'=>'','email_address'=>'','full_address'=>'','idtype'=>'','idnumber'=>'','percentage_value'=>'');
    $html='<p class="text-muted">Every business lead needs at least one shareholder (Off takers included). As on the admin form, each shareholder needs a title, names, gender, nationality, phone, email, ID type and number, and share %. Clear all of a shareholder&#039;s fields to remove them.</p><div id="shareholder-rows">';
    foreach(($lead->shareholders ?: array($blank)) as $s){
        $html.='<div class="row shareholder-row border-bottom m-b-10">'
        .'<input type="hidden" name="id[]" value="'.(isset($s->id)?(int)$s->id:'').'">'
        .'<div class="col-md-2"><label class="form-label">Title</label>'.$row_select('title',$opts('shareholder_title'),$s->title).'</div>'
        .'<div class="col-md-3"><label class="form-label">First name</label><input class="form-control" name="first_name[]" value="'.$esc($s->first_name).'"></div>'
        .'<div class="col-md-3"><label class="form-label">Last name</label><input class="form-control" name="last_name[]" value="'.$esc($s->last_name).'"></div>'
        .'<div class="col-md-2"><label class="form-label">Gender <span class="text-danger">*</span></label>'.$row_select('gender',$opts('shareholder_gender'),$s->gender).'</div>'
        .'<div class="col-md-2"><label class="form-label">Nationality</label>'.$row_select('nationality',$nationality_options,$s->nationality).'</div>'
        .'<div class="col-md-3"><label class="form-label">Phone</label><input class="form-control" name="phone_number[]" value="'.$esc($s->phone_number).'"></div>'
        .'<div class="col-md-3"><label class="form-label">Email</label><input type="email" class="form-control" name="email_address[]" value="'.$esc($s->email_address).'"></div>'
        .'<div class="col-md-3"><label class="form-label">ID type</label>'.$row_select('idtype',$opts('shareholder_idtype'),$s->idtype).'</div>'
        .'<div class="col-md-3"><label class="form-label">ID number</label><input class="form-control" name="idnumber[]" value="'.$esc($s->idnumber).'"></div>'
        .'<div class="col-md-6"><label class="form-label">Address</label><input class="form-control" name="full_address[]" value="'.$esc($s->full_address).'"></div>'
        .'<div class="col-md-3"><label class="form-label">Share %</label><input type="number" step="0.01" class="form-control" name="percentage_value[]" value="'.$esc($s->percentage_value).'"></div></div>';
    }
    echo $card('fa-users','Shareholder Information',$html.'</div><button type="button" class="btn btn-sm btn-light" id="add-shareholder-row">Add shareholder</button>'
        .'<script>document.getElementById("add-shareholder-row").onclick=function(){var c=document.getElementById("shareholder-rows"),n=c.querySelector(".shareholder-row").cloneNode(true);n.querySelectorAll("input").forEach(function(i){i.value=""});n.querySelectorAll("select").forEach(function(s){s.value=""});c.appendChild(n)};</script>');
elseif($step==='documents'):
    echo '<p class="text-muted">Upload the company documents below.</p>';
endif;
