<?php
$shareholders = get_all('shareholders');
$b = $this->Branches_model->get_all();
$countryd = $this->Geo_countries_model->get_all();

// Zambian provinces array
$zambian_provinces = [
    'Central' => 'Central Province',
    'Copperbelt' => 'Copperbelt Province',
    'Eastern' => 'Eastern Province',
    'Luapula' => 'Luapula Province',
    'Lusaka' => 'Lusaka Province',
    'Muchinga' => 'Muchinga Province',
    'Northern' => 'Northern Province',
    'North-Western' => 'North-Western Province',
    'Southern' => 'Southern Province',
    'Western' => 'Western Province'
];

// Get existing shareholders for this corporate customer
$existing_shareholders = get_all_shareholders($id);
?>

<div class="main-content">
    <div class="page-header">
        <h2 class="header-title">Corporate Customers</h2>
        <div class="header-sub-title">
            <nav class="breadcrumb breadcrumb-dash">
                <a href="<?php echo base_url('Admin')?>" class="breadcrumb-item"><i class="anticon anticon-home m-r-5"></i>Home</a>
                <a class="breadcrumb-item" href="#">-</a>
                <span class="breadcrumb-item active">Edit Corporate Customer</span>
            </nav>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="border: thick #0268bc solid;border-radius: 14px;">

            <h2 style="margin-top:0px">Corporate_customers <?php echo $button ?></h2>

            <form id="corporateForm"  action="<?php echo $action; ?>" method="POST" enctype="multipart/form-data">
                <p class="text-muted">Maximum file size: 100 MB per document, including shareholder identification files. Maximum combined submission: 1 GB.</p>
                <div class="row">
                    <div class="col-lg-6">
                        <p>Corporate Customer Information</p>
                        <div class="shareholder-container form-row">

                            <div class="form-group col-6">
                                <label for="varchar">Entity Name * <?php echo form_error('EntityName') ?></label>
                                <input type="text" class="form-control" name="EntityName" id="EntityName" placeholder="EntityName" value="<?php echo $EntityName; ?>" required />
                            </div>
                            <div class="form-group col-6">
                                <label for="entity_type">Entity Type * <?php echo form_error('entity_type') ?></label>
                                <select class="form-control" name="entity_type" id="entity_type" required>
                                    <option value="">Select Entity Type</option>
                                    <option value="Sole Proprietorship" <?php echo ($entity_type == 'Sole Proprietorship') ? 'selected' : ''; ?>>Sole Proprietorship</option>
                                    <option value="Partnership" <?php echo ($entity_type == 'Partnership') ? 'selected' : ''; ?>>Partnership</option>
                                    <option value="Limited Company" <?php echo ($entity_type == 'Limited Company') ? 'selected' : ''; ?>>Limited Company</option>
                                    <option value="Government Entity" <?php echo ($entity_type == 'Government Entity') ? 'selected' : ''; ?>>Government Entity</option>
                                    <option value="Non Government Entity" <?php echo ($entity_type == 'Non Government Entity') ? 'selected' : ''; ?>>Non Government Entity</option>
                                </select>
                            </div>
                            <div class="form-group col-6">
                                <label for="entity_type">Category * <?php echo form_error('category') ?></label>
                                <select class="form-control" name="category" id="category" required>
                                    <option value="">Select category</option>
                                    <option value="client" <?php echo ($category == 'client') ? 'selected' : ''; ?>>Client</option>
                                    <option value="off_taker" <?php echo ($category == 'off_taker') ? 'selected' : ''; ?>>Off taker</option>
                                </select>
                                <small class="form-text text-muted">Note: Shareholder information is not required for Off taker category</small>
                            </div>
                            <div class="form-group col-6">
                                <label for="date">Date Of Incorporation  <?php echo form_error('DateOfIncorporation') ?></label>
                                <input type="date" class="form-control" name="DateOfIncorporation" id="DateOfIncorporation" placeholder="DateOfIncorporation" value="<?php echo $DateOfIncorporation; ?>" />
                            </div>
                            <div class="form-group col-6">
                                <label for="varchar">Registration Number <?php echo form_error('RegistrationNumber') ?></label>
                                <input type="text" class="form-control" name="RegistrationNumber" id="RegistrationNumber" placeholder="RegistrationNumber" value="<?php echo $RegistrationNumber; ?>" />
                            </div>

                            <div class="form-group col-6">
                                <label for="varchar">Tax Identification Number <?php echo form_error('TaxIdentificationNumber') ?></label>
                                <input type="text" class="form-control" name="TaxIdentificationNumber" id="TaxIdentificationNumber" placeholder="TaxIdentificationNumber" value="<?php echo $TaxIdentificationNumber; ?>" />
                            </div>
                            <!-- Updated Nature of Business Select -->
                            <div class="form-group col-6">
                                <label for="nature_of_business">Nature of business <?php echo form_error('nature_of_business') ?></label>
                                <select class="form-control select2" name="nature_of_business" id="nature_of_business">
                                    <option value="" <?php echo ($nature_of_business == '') ? 'selected' : ''; ?>>-- Select Nature of Business --</option>
                                    <option value="Agriculture" <?php echo ($nature_of_business == 'Agriculture') ? 'selected' : ''; ?>>Agriculture</option>
                                    <option value="Mining" <?php echo ($nature_of_business == 'Mining') ? 'selected' : ''; ?>>Mining</option>
                                    <option value="Manufacturing" <?php echo ($nature_of_business == 'Manufacturing') ? 'selected' : ''; ?>>Manufacturing</option>
                                    <option value="Construction" <?php echo ($nature_of_business == 'Construction') ? 'selected' : ''; ?>>Construction</option>
                                    <option value="Retail Trade" <?php echo ($nature_of_business == 'Retail Trade') ? 'selected' : ''; ?>>Retail Trade</option>
                                    <option value="Wholesale Trade" <?php echo ($nature_of_business == 'Wholesale Trade') ? 'selected' : ''; ?>>Wholesale Trade</option>
                                    <option value="Transportation" <?php echo ($nature_of_business == 'Transportation') ? 'selected' : ''; ?>>Transportation & Logistics</option>
                                    <option value="Hospitality" <?php echo ($nature_of_business == 'Hospitality') ? 'selected' : ''; ?>>Hospitality & Tourism</option>
                                    <option value="Financial Services" <?php echo ($nature_of_business == 'Financial Services') ? 'selected' : ''; ?>>Financial Services</option>
                                    <option value="Real Estate" <?php echo ($nature_of_business == 'Real Estate') ? 'selected' : ''; ?>>Real Estate</option>
                                    <option value="Information Technology" <?php echo ($nature_of_business == 'Information Technology') ? 'selected' : ''; ?>>Information Technology</option>
                                    <option value="Healthcare" <?php echo ($nature_of_business == 'Healthcare') ? 'selected' : ''; ?>>Healthcare</option>
                                    <option value="Education" <?php echo ($nature_of_business == 'Education') ? 'selected' : ''; ?>>Education</option>
                                    <option value="Energy" <?php echo ($nature_of_business == 'Energy') ? 'selected' : ''; ?>>Energy & Utilities</option>
                                    <option value="Telecommunications" <?php echo ($nature_of_business == 'Telecommunications') ? 'selected' : ''; ?>>Telecommunications</option>
                                    <option value="Media" <?php echo ($nature_of_business == 'Media') ? 'selected' : ''; ?>>Media & Entertainment</option>
                                    <option value="Professional Services" <?php echo ($nature_of_business == 'Professional Services') ? 'selected' : ''; ?>>Professional Services</option>
                                    <option value="Food & Beverage" <?php echo ($nature_of_business == 'Food & Beverage') ? 'selected' : ''; ?>>Food & Beverage</option>
                                    <option value="Textile & Clothing" <?php echo ($nature_of_business == 'Textile & Clothing') ? 'selected' : ''; ?>>Textile & Clothing</option>
                                    <option value="Import/Export" <?php echo ($nature_of_business == 'Import/Export') ? 'selected' : ''; ?>>Import/Export</option>
                                    <option value="Non-profit Organization" <?php echo ($nature_of_business == 'Non-profit Organization') ? 'selected' : ''; ?>>Non-profit Organization</option>
                                    <option value="Other" <?php echo ($nature_of_business == 'Other') ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>

                            <!-- Industry Sector Select -->
                            <div class="form-group col-6">
                                <label for="industry_sector">Industry sector <?php echo form_error('industry_sector') ?></label>
                                <select class="form-control select2" name="industry_sector" id="industry_sector">
                                    <option value="" <?php echo ($industry_sector == '') ? 'selected' : ''; ?>>-- Select Industry Sector --</option>
                                    <option value="Agriculture" <?php echo ($industry_sector == 'Agriculture') ? 'selected' : ''; ?>>Agriculture, Forestry & Fishing</option>
                                    <option value="Mining" <?php echo ($industry_sector == 'Mining') ? 'selected' : ''; ?>>Mining & Extraction</option>
                                    <option value="Manufacturing" <?php echo ($industry_sector == 'Manufacturing') ? 'selected' : ''; ?>>Manufacturing</option>
                                    <option value="Construction" <?php echo ($industry_sector == 'Construction') ? 'selected' : ''; ?>>Construction</option>
                                    <option value="Wholesale Trade" <?php echo ($industry_sector == 'Wholesale Trade') ? 'selected' : ''; ?>>Wholesale Trade</option>
                                    <option value="Retail Trade" <?php echo ($industry_sector == 'Retail Trade') ? 'selected' : ''; ?>>Retail Trade</option>
                                    <option value="Transportation" <?php echo ($industry_sector == 'Transportation') ? 'selected' : ''; ?>>Transportation & Logistics</option>
                                    <option value="Information Technology" <?php echo ($industry_sector == 'Information Technology') ? 'selected' : ''; ?>>Information Technology</option>
                                    <option value="Finance" <?php echo ($industry_sector == 'Finance') ? 'selected' : ''; ?>>Finance & Insurance</option>
                                    <option value="Real Estate" <?php echo ($industry_sector == 'Real Estate') ? 'selected' : ''; ?>>Real Estate</option>
                                    <option value="Professional Services" <?php echo ($industry_sector == 'Professional Services') ? 'selected' : ''; ?>>Professional & Business Services</option>
                                    <option value="Education" <?php echo ($industry_sector == 'Education') ? 'selected' : ''; ?>>Education Services</option>
                                    <option value="Healthcare" <?php echo ($industry_sector == 'Healthcare') ? 'selected' : ''; ?>>Healthcare & Social Assistance</option>
                                    <option value="Arts" <?php echo ($industry_sector == 'Arts') ? 'selected' : ''; ?>>Arts, Entertainment & Recreation</option>
                                    <option value="Hospitality" <?php echo ($industry_sector == 'Hospitality') ? 'selected' : ''; ?>>Accommodation & Food Services</option>
                                    <option value="Public Administration" <?php echo ($industry_sector == 'Public Administration') ? 'selected' : ''; ?>>Public Administration</option>
                                    <option value="Energy" <?php echo ($industry_sector == 'Energy') ? 'selected' : ''; ?>>Energy & Utilities</option>
                                    <option value="Telecommunications" <?php echo ($industry_sector == 'Telecommunications') ? 'selected' : ''; ?>>Telecommunications</option>
                                    <option value="Media" <?php echo ($industry_sector == 'Media') ? 'selected' : ''; ?>>Media & Communications</option>
                                    <option value="Other" <?php echo ($industry_sector == 'Other') ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                            <div class="form-group col-6">
                                <label for="varchar">Country <?php echo form_error('Country') ?></label>
                                <select class="form-control select2" name="Country">
                                    <option value="">--select--</option>
                                    <?php

                                    foreach ($countryd as $item){
                                        ?>
                                        <option value="<?php echo $item->code; ?>" <?php if($item->code==$Country){echo "selected";} ?>><?php echo $item->name?></option>

                                        <?php
                                    }
                                    ?>
                                </select>

                            </div>
                            <div class="form-group col-6">
                                <label for="int">Branch <?php echo form_error('Branch') ?></label>

                                <select  class="form-control" name="Branch" id="Branch">
                                    <option value="">--Select branch --</option>
                                    <?php

                                    foreach ($b as $item1){
                                        ?>
                                        <option value="<?php echo $item1->id; ?>" <?php if($item1->id==$Branch){echo "selected";} ?>><?php echo $item1->BranchName?></option>

                                        <?php
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="form-group col-6">
                                <label for="int">Street <?php echo form_error('street') ?></label>
                                <input type="text" class="form-control" name="street" id="street" placeholder="Street" value="<?php echo $street; ?>" />
                            </div>
                            <div class="form-group col-6">
                                <label for="int">City/Town <?php echo form_error('city_town') ?></label>
                                <input type="text" class="form-control" name="city_town" id="city_town" placeholder="city_town" value="<?php echo $city_town; ?>" />
                            </div>
                            <!-- Updated Province dropdown -->
                            <div class="form-group col-6">
                                <label for="province">Province <?php echo form_error('province') ?></label>
                                <select class="form-control select2" name="province" id="province">
                                    <option value="">-- Select Province --</option>
                                    <?php foreach ($zambian_provinces as $code => $name): ?>
                                        <option value="<?php echo $code; ?>" <?php echo ($province == $code) ? 'selected' : ''; ?>><?php echo $name; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group col-6">
                                <label for="int">Postal/Code <?php echo form_error('postal_code') ?></label>
                                <input type="text" class="form-control" name="postal_code" id="postal_code" placeholder="postal_code" value="<?php echo $postal_code; ?>" />
                            </div>
                            <div class="form-group col-6">
                                <label for="int">Contact Email * <?php echo form_error('contact_email') ?></label>
                                <input type="email" class="form-control" name="contact_email" id="contact_email" placeholder="email@company.com" value="<?php echo $contact_email; ?>" required />
                            </div>

                            <div class="form-group col-6">
                                <label for="int">Phone Number * <?php echo form_error('phone_number') ?></label>
                                <div class="input-group">
                                    <select class="form-control" name="phone_country_code" id="phone_country_code" style="max-width: 110px; flex: 0 0 110px;">
                                        <option value="+260">+260 ZM</option>
                                        <option value="+27">+27 ZA</option>
                                        <option value="+263">+263 ZW</option>
                                        <option value="+265">+265 MW</option>
                                        <option value="+258">+258 MZ</option>
                                        <option value="+267">+267 BW</option>
                                        <option value="+264">+264 NA</option>
                                        <option value="+243">+243 CD</option>
                                        <option value="+255">+255 TZ</option>
                                        <option value="+254">+254 KE</option>
                                    </select>
                                    <?php
                                    $corp_phone_display = '';
                                    if (!empty($phone_number) && !is_array($phone_number)) {
                                        $corp_phone_display = preg_replace('/^\+\d{1,3}/', '', $phone_number);
                                    }
                                    ?>
                                    <input type="text" class="form-control" name="phone_number_input" id="phone_number_input"
                                           placeholder="9XXXXXXXX" value="<?php echo html_escape($corp_phone_display); ?>"
                                           pattern="[789][0-9]{3,}" minlength="4" required
                                           title="Enter at least 4 digits starting with 7, 8, or 9" />
                                </div>
                                <small class="text-muted">At least 4 digits starting with 7, 8, or 9</small>
                            </div>

                            <div class="form-group col-6">
                                <label for="int">Website <?php echo form_error('website') ?></label>
                                <input type="text" class="form-control" name="website" id="website" placeholder="website" value="<?php echo $website; ?>" />
                            </div>
                            <!-- Add textarea for Key Management Info -->
                            <div class="form-group col-12">
                                <label for="key_management_info">Key Management Info <?php echo form_error('key_management_info') ?></label>
                                <textarea class="form-control" name="key_management_info" id="key_management_info" rows="3" placeholder="Enter key management information"><?php echo isset($key_management_info) ? $key_management_info : ''; ?></textarea>
                            </div>
                            <!-- Add textarea for Business Info -->
                            <div class="form-group col-12">
                                <label for="business_info">Business Info <?php echo form_error('business_info') ?></label>
                                <textarea class="form-control" name="business_info" id="business_info" rows="3" placeholder="Enter business information"><?php echo isset($business_info) ? $business_info : ''; ?></textarea>
                            </div>

                            <!-- Financial Year End and Employee Count Fields -->
                            <div class="form-group col-6">
                                <label for="financial_year_end">Financial Year End</label>
                                <input type="date" class="form-control" name="financial_year_end" id="financial_year_end" value="<?php echo isset($financial_year_end) ? $financial_year_end : ''; ?>" />
                            </div>
                            <div class="form-group col-3">
                                <label for="casual_employees">Casual Employees</label>
                                <input type="number" class="form-control" name="casual_employees" id="casual_employees" min="0" value="<?php echo isset($casual_employees) ? $casual_employees : '0'; ?>" />
                            </div>
                            <div class="form-group col-3">
                                <label for="permanent_employees">Permanent Employees</label>
                                <input type="number" class="form-control" name="permanent_employees" id="permanent_employees" min="0" value="<?php echo isset($permanent_employees) ? $permanent_employees : '0'; ?>" />
                            </div>

                            <!-- Updated file upload sections - made optional -->
                            <div class="form-group col-4">
                                <br>
                                <label for="ifid">Upload Company Certificate <span class="text-muted">(Optional)</span></label>
                                <input type="file" name="company_certificate" style="display: block" placeholder="Attachment" class="form-control">
                                <?php if (!empty($company_certificate)): ?>
                                    <small class="text-muted">Current file: <?php echo basename($company_certificate); ?></small>
                                <?php endif; ?>
                            </div>
                            <div class="form-group col-4">
                                <br>
                                <label for="ifid">Upload Proof physical address <span class="text-muted">(Optional)</span></label>
                                <input type="file" name="proof_physical_address" style="display: block" placeholder="Attachment" class="form-control">
                                <?php if (!empty($proof_physical_address)): ?>
                                    <small class="text-muted">Current file: <?php echo basename($proof_physical_address); ?></small>
                                <?php endif; ?>
                            </div>
                            <div class="form-group col-4">
                                <br>
                                <label for="ifid">Upload Financial Statements (last 2 years) <span class="text-muted">(Optional)</span></label>
                                <input type="file" name="financial_statement" style="display: block" placeholder="Attachment" class="form-control">
                                <?php if (!empty($financial_statement)): ?>
                                    <small class="text-muted">Current file: <?php echo basename($financial_statement); ?></small>
                                <?php endif; ?>
                            </div>

                            <div class="form-group col-4">
                                <br>
                                <label for="ifid">Upload Tax Clearance Certificate <span class="text-muted">(Optional)</span></label>
                                <input type="file" name="tax_id_doc" style="display: block" placeholder="Attachment" class="form-control">
                                <?php if (!empty($tax_id_doc)): ?>
                                    <small class="text-muted">Current file: <?php echo basename($tax_id_doc); ?></small>
                                <?php endif; ?>
                            </div>

                            <?php
                            $additional_documents = array(
                                'director_nrc_copies' => 'Copies of NRCs for the Directors',
                                'articles_of_association' => 'Articles of Association',
                                'business_profile' => 'Business Profile',
                                'pacra_printout' => 'PACRA Printout',
                            );
                            foreach ($additional_documents as $field => $label): ?>
                                <div class='form-group col-4'>
                                    <br><label><?php echo $label; ?> <span class='text-muted'>(Optional)</span></label>
                                    <input type='file' name='<?php echo $field; ?>' accept='.pdf,.doc,.docx,.jpg,.jpeg,.png' class='form-control'>
                                    <?php if (!empty($$field)): ?><small class='text-muted'>Current file: <?php echo basename($$field); ?></small><?php endif; ?>
                                </div>
                            <?php endforeach; ?>

                        </div>
                    </div>
                    <div class="col-lg-6">
                        <p>Shareholder Information</p>
                        <div id="shareholdersTable">
                            <?php if (!empty($existing_shareholders)): ?>
                                <?php foreach ($existing_shareholders as $index => $shareholder): ?>
                                    <div class="shareholder-container">
                                        <div class="shareholder-title">Shareholder #<?php echo $index + 1; ?></div>
                                        <input type="hidden" name="shareholder_id[]" value="<?php echo $shareholder->id; ?>">
                                        <table>
                                            <tr>
                                                <td>Title *</td>
                                                <td><select class="form-control" name="title[]" required>
                                                        <option value="">--select--</option>
                                                        <option value="Mr" <?php echo ($shareholder->title == 'Mr') ? 'selected' : ''; ?>>Mr</option>
                                                        <option value="Mrs" <?php echo ($shareholder->title == 'Mrs') ? 'selected' : ''; ?>>Mrs</option>
                                                        <option value="Miss" <?php echo ($shareholder->title == 'Miss') ? 'selected' : ''; ?>>Miss</option>
                                                        <option value="Dr" <?php echo ($shareholder->title == 'Dr') ? 'selected' : ''; ?>>Dr</option>
                                                        <option value="Prof" <?php echo ($shareholder->title == 'Prof') ? 'selected' : ''; ?>>Prof</option>
                                                        <option value="Rev" <?php echo ($shareholder->title == 'Rev') ? 'selected' : ''; ?>>Rev</option>
                                                        <option value="Bishop" <?php echo ($shareholder->title == 'Bishop') ? 'selected' : ''; ?>>Bishop</option>
                                                        <option value="Other" <?php echo ($shareholder->title == 'Other') ? 'selected' : ''; ?>>Other</option>
                                                    </select>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>First Name *</td>
                                                <td><input type="text" class="form-control" name="first_name[]" value="<?php echo $shareholder->first_name; ?>" required></td>
                                            </tr>
                                            <tr>
                                                <td>Last Name *</td>
                                                <td><input type="text" class="form-control" name="last_name[]" value="<?php echo $shareholder->last_name; ?>" required></td>
                                            </tr>
                                            <tr>
                                                <td>Gender *</td>
                                                <td>
                                                    <select class="form-control" name="gender[]" >
                                                        <option value="">--select--</option>
                                                        <option value="male" <?php echo ($shareholder->gender == 'male') ? 'selected' : ''; ?>>Male</option>
                                                        <option value="female" <?php echo ($shareholder->gender == 'female') ? 'selected' : ''; ?>>Female</option>
                                                    </select>
                                                </td>
                                            </tr>

                                            <tr>
                                                <td>Nationality *</td>
                                                <td>
                                                    <select class="form-control select2" type="text" name="nationality[]" required>
                                                        <option value="">--select country--</option>
                                                        <?php
                                                        foreach ($countryd as $c){
                                                            ?>
                                                            <option value="<?php echo $c->code; ?>" <?php echo ($shareholder->nationality == $c->code) ? 'selected' : ''; ?>><?php echo $c->name; ?></option>
                                                            <?php
                                                        }
                                                        ?>
                                                    </select>
                                                </td>

                                            </tr>
                                            <tr>
                                                <td>Phone Number *</td>
                                                <td><input class="form-control" type="text" name="phone_number[]" value="<?php echo $shareholder->phone_number; ?>" required></td>
                                            </tr>
                                            <tr>
                                                <td>Email Address *</td>
                                                <td><input class="form-control" type="email" name="email_address[]" value="<?php echo $shareholder->email_address; ?>" required></td>
                                            </tr>
                                            <tr>
                                                <td>Full Address </td>
                                                <td><textarea class="form-control" type="text" name="full_address[]" ><?php echo $shareholder->full_address; ?></textarea></td>
                                            </tr>
                                            <tr>
                                                <td>ID Type *</td>
                                                <td>
                                                    <select class="form-control" name="idtype[]" required>
                                                        <option value="NATIONAL_IDENTITY_CARD" <?php echo ($shareholder->idtype == 'NATIONAL_IDENTITY_CARD') ? 'selected' : ''; ?>>National ID</option>
                                                        <option value="PASSPORT" <?php echo ($shareholder->idtype == 'PASSPORT') ? 'selected' : ''; ?>>Passport</option>
                                                        <option value="WORK_PERMIT" <?php echo ($shareholder->idtype == 'WORK_PERMIT') ? 'selected' : ''; ?>>Work Permit</option>
                                                        <option value="DRIVER_LICENSE" <?php echo ($shareholder->idtype == 'DRIVER_LICENSE') ? 'selected' : ''; ?>>Driver's License</option>
                                                        <option value="NONE" <?php echo ($shareholder->idtype == 'NONE') ? 'selected' : ''; ?>>None</option>
                                                    </select>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>Identity Number *</td>
                                                <td><input class="form-control" type="text" name="idnumber[]" value="<?php echo isset($shareholder->idnumber) ? $shareholder->idnumber : ''; ?>" placeholder="Enter ID number" required></td>
                                            </tr>
                                            <tr>
                                                <td>ID File <span class="text-muted">(Optional)</span></td>
                                                <td>
                                                    <input class="form-control" style="display: block !important;"  type="file" name="idfile[]">
                                                    <?php if (!empty($shareholder->idfile)): ?>
                                                        <small class="text-muted">Current file: <?php echo basename($shareholder->idfile); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>Ownership share value (%) *</td>
                                                <td><input class="form-control" style="display: block !important;"  type="number" name="percentage_value[]" value="<?php echo $shareholder->percentage_value; ?>" required></td>
                                            </tr>
                                            <tr>
                                                <td></td>
                                                <td><button type="button" class="removeRow btn btn-danger btn-sm">Remove Shareholder</button></td>
                                            </tr>
                                        </table>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="shareholder-container">
                                    <div class="shareholder-title">Shareholder #1</div>
                                    <table>
                                        <tr>
                                            <td>Title *</td>
                                            <td><select class="form-control" name="title[]" required>
                                                    <option value="">--select--</option>
                                                    <option value="Mr">Mr</option>
                                                    <option value="Mrs">Mrs</option>
                                                    <option value="Miss">Miss</option>
                                                    <option value="Dr">Dr</option>
                                                    <option value="Prof">Prof</option>
                                                    <option value="Rev">Rev</option>
                                                    <option value="Bishop">Bishop</option>
                                                    <option value="Other">Other</option>
                                                </select>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td>First Name *</td>
                                            <td><input type="text" class="form-control" name="first_name[]" required></td>
                                        </tr>
                                        <tr>
                                            <td>Last Name *</td>
                                            <td><input type="text" class="form-control" name="last_name[]" required></td>
                                        </tr>
                                        <tr>
                                            <td>Gender *</td>
                                            <td>
                                                <select class="form-control" name="gender[]" >
                                                    <option value="">--select--</option>
                                                    <option value="male">Male</option>
                                                    <option value="female">Female</option>
                                                </select>
                                            </td>
                                        </tr>

                                        <tr>
                                            <td>Nationality *</td>
                                            <td>
                                                <select class="form-control select2" type="text" name="nationality[]" required>
                                                    <option value="">--select country--</option>
                                                    <?php
                                                    foreach ($countryd as $c){
                                                        ?>
                                                        <option value="<?php echo $c->code; ?>"><?php echo $c->name; ?></option>
                                                        <?php
                                                    }
                                                    ?>
                                                </select>
                                            </td>

                                        </tr>
                                        <tr>
                                            <td>Phone Number *</td>
                                            <td><input class="form-control" type="text" name="phone_number[]" required></td>
                                        </tr>
                                        <tr>
                                            <td>Email Address *</td>
                                            <td><input class="form-control" type="email" name="email_address[]" required></td>
                                        </tr>
                                        <tr>
                                            <td>Full Address </td>
                                            <td><textarea class="form-control" type="text" name="full_address[]" >Address here</textarea></td>
                                        </tr>
                                        <tr>
                                            <td>ID Type *</td>
                                            <td>
                                                <select class="form-control" name="idtype[]" required>
                                                    <option value="NATIONAL_IDENTITY_CARD">National ID</option>
                                                    <option value="PASSPORT">Passport</option>
                                                    <option value="WORK_PERMIT">Work Permit</option>
                                                    <option value="DRIVER_LICENSE">Driver's License</option>
                                                    <option value="NONE">None</option>
                                                </select>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td>Identity Number *</td>
                                            <td><input class="form-control" type="text" name="idnumber[]" placeholder="Enter ID number" required></td>
                                        </tr>
                                        <tr>
                                            <td>ID File <span class="text-muted">(Optional)</span></td>
                                            <td><input class="form-control" style="display: block !important;"  type="file" name="idfile[]"></td>
                                        </tr>
                                        <tr>
                                            <td>Ownership share value (%) *</td>
                                            <td><input class="form-control" style="display: block !important;"  type="number" name="percentage_value[]" required></td>
                                        </tr>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                        <button type="button" id="addRow">Add Shareholder</button>

                    </div>
                </div>
                <input type="hidden" name="id" value="<?php echo $id; ?>" />
                <button type="submit" class="btn btn-danger">Update</button>
            </form>

        </div>
    </div>
</div>
