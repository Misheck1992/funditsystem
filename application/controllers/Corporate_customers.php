<?php

if (!defined('BASEPATH'))
    exit('No direct script access allowed');

class Corporate_customers extends CI_Controller
{
    const MAX_UPLOAD_SIZE_KB = 102400; // 100 MB per file; CodeIgniter uses KB.

    function __construct()
    {
        parent::__construct();
        // PHP discards the entire form when post_max_size is exceeded.
        // Stop before any customer data is changed or upload is attempted.
        $post_limit = trim((string) ini_get('post_max_size'));
        $post_limit_bytes = (float) $post_limit;
        switch (strtolower(substr($post_limit, -1))) {
            case 'g': $post_limit_bytes *= 1024;
            case 'm': $post_limit_bytes *= 1024;
            case 'k': $post_limit_bytes *= 1024;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $post_limit_bytes > 0
            && (float) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $post_limit_bytes) {
            show_error('The combined upload exceeds the server request limit (' . html_escape($post_limit) . '). Upload fewer files at a time. Each file may be up to 100 MB; the server must also be configured for this limit.', 413, 'Upload too large');
            return;
        }
        $this->load->model('Corporate_customers_model');
        $this->load->model('Geo_countries_model');
        $this->load->model('Individual_customers_model');
        $this->load->model('Branches_model');
        $this->load->model('Authorized_signitories_model');
        $this->load->model('Currency_model');
        $this->load->model('Account_model');
        $this->load->model('Corporate_shareholders_model');
        $this->load->library('form_validation');
        $this->load->model('Shareholders_model');
        $this->load->model('File_library_model');
        $this->load->model('File_shares_model');
        $this->load->model('File_folders_model');
        $this->load->model('File_folder_mapping_model');
    }

    public function index()
    {


        $data = array(
            'corporate_customers_data' => $this->Corporate_customers_model->get_all(),

        );
        $menu_toggle['toggles'] = 55;
        $this->load->view('admin/header', $menu_toggle);
        $this->load->view('corporate_customers/corporate_customers_list',$data);
        $this->load->view('admin/footer');

    }
    public function approve()
    {


        $data = array(
            'corporate_customers_data' => $this->Corporate_customers_model->get_status('Not Approved')

        );
        $menu_toggle['toggles'] = 55;
        $this->load->view('admin/header',$menu_toggle);
        $this->load->view('corporate_customers/approve',$data);
        $this->load->view('admin/footer');
    }
    public function approved()
    {



        $data = array(
            'corporate_customers_data' => $this->Corporate_customers_model->get_status('Approved')

        );
        $menu_toggle['toggles'] = 55;
        $this->load->view('admin/header',$menu_toggle);
        $this->load->view('corporate_customers/approved',$data);
        $this->load->view('admin/footer');
    }
    public function read($id)
    {
        $row = $this->Corporate_customers_model->get_by_id($id);
        if ($row) {
            $data = array(
		'id' => $row->id,
		'EntityName' => $row->EntityName,
        'approval_status' => $row->approval_status,
		'DateOfIncorporation' => $row->DateOfIncorporation,
		'RegistrationNumber' => $row->RegistrationNumber,
                'entity_type' => $row->entity_type,
		'category' => $row->category,

		'ClientId' => $row->ClientId,
		'TaxIdentificationNumber' => $row->TaxIdentificationNumber,
		'Country' => $row->Country,
		'Branch' => $row->Branch,
		'Status' => $row->Status,
                'nature_of_business'=>$row->nature_of_business,
                'industry_sector'=>$row->industry_sector,
                'street'=>$row->street,
                'city_town'=>$row->city_town,
                'province'=>$row->province,
                'postal_code'=>$row->postal_code,
                'phone_number'=>$row->phone_number,
                'contact_email'=>$row->contact_email,
                'website'=>$row->website,
                'key_management_info' => $row->key_management_info,
                'business_info' => $row->business_info,
                'financial_year_end' => $row->financial_year_end,
                'casual_employees' => $row->casual_employees,
                'permanent_employees' => $row->permanent_employees,
		'LastUpdatedOn' => $row->LastUpdatedOn,
		'CreatedOn' => $row->CreatedOn,
		'company_certificate' =>  $row->company_certificate,
		'tax_id_doc' =>  $row->tax_id_doc,
                'proof_physical_address' =>  $row->proof_physical_address,
		'financial_statement' =>  $row->financial_statement,
                'director_nrc_copies' => $row->director_nrc_copies,
                'articles_of_association' => $row->articles_of_association,
                'business_profile' => $row->business_profile,
                'pacra_printout' => $row->pacra_printout
	    );

            // Load linked individual customer if set
            $data['linked_individual'] = null;
            if (!empty($row->linked_individual_id)) {
                $data['linked_individual'] = get_by_id('individual_customers', 'id', $row->linked_individual_id);
            }

            $menu_toggle['toggles'] = 55;
            $this->load->view('admin/header',$menu_toggle);
            $this->load->view('corporate_customers/corporate_customers_read',$data);
            $this->load->view('admin/footer');
        } else {
            $this->session->set_flashdata('message', 'Record Not Found');
            redirect(site_url('corporate_customers'));
        }
    }

    /**
     * Download a corporate document while supporting both the old root upload
     * layout and the newer per-company folder layout.
     */
    public function download_document($corporate_id, $document_type)
    {
        $allowed_fields = array(
            'company_certificate',
            'proof_physical_address',
            'financial_statement',
            'tax_id_doc',
            'director_nrc_copies',
            'articles_of_association',
            'business_profile',
            'pacra_printout'
        );

        if (!in_array($document_type, $allowed_fields, true)) {
            show_404();
            return;
        }

        $customer = $this->Corporate_customers_model->get_by_id((int) $corporate_id);
        if (!$customer || empty($customer->{$document_type})) {
            show_404();
            return;
        }

        $file = $this->resolve_corporate_upload(
            $customer->{$document_type},
            $customer->EntityName,
            false
        );

        if (!$file) {
            log_message(
                'error',
                'Corporate document not found. Customer ID: ' . (int) $corporate_id .
                ', type: ' . $document_type .
                ', stored value: ' . $customer->{$document_type}
            );
            show_404();
            return;
        }

        $this->load->helper('download');
        force_download($file, null);
    }

    /**
     * Download the actual KYC document belonging to a shareholder.
     */
    public function download_shareholder_kyc($corporate_id, $shareholder_id)
    {
        $customer = $this->Corporate_customers_model->get_by_id((int) $corporate_id);
        $shareholder = $this->Shareholders_model->get_by_id((int) $shareholder_id);

        if (!$customer || !$shareholder || empty($shareholder->idfile)) {
            show_404();
            return;
        }

        $is_linked = $this->db
            ->where('corporate_id', (int) $corporate_id)
            ->where('shareholder_id', (int) $shareholder_id)
            ->get('corporate_shareholders')
            ->row();

        if (!$is_linked) {
            show_404();
            return;
        }

        $file = $this->resolve_corporate_upload(
            $shareholder->idfile,
            $customer->EntityName,
            true
        );

        if (!$file) {
            log_message(
                'error',
                'Shareholder KYC file not found. Corporate ID: ' . (int) $corporate_id .
                ', shareholder ID: ' . (int) $shareholder_id .
                ', stored value: ' . $shareholder->idfile
            );
            show_404();
            return;
        }

        $this->load->helper('download');
        force_download($file, null);
    }

    /**
     * Resolve upload paths created by different versions of the application.
     * Only files below FCPATH/uploads are eligible.
     */
    private function resolve_corporate_upload($stored_path, $entity_name, $include_shareholders)
    {
        $upload_root = realpath(FCPATH . 'uploads');
        if (!$upload_root) {
            return false;
        }

        $stored_path = str_replace('\\', '/', trim($stored_path));
        $relative_path = preg_replace('#^uploads/#i', '', ltrim($stored_path, '/'));
        $file_name = basename($relative_path);

        $directories = array($upload_root);
        $entity_directory = $this->find_case_insensitive_entry(
            $upload_root,
            basename(str_replace('\\', '/', $entity_name)),
            true
        );

        if ($entity_directory) {
            $directories[] = $entity_directory;
            if ($include_shareholders) {
                $shareholders_directory = $this->find_case_insensitive_entry(
                    $entity_directory,
                    'shareholders',
                    true
                );
                if ($shareholders_directory) {
                    $directories[] = $shareholders_directory;
                }
            }
        }

        // First try the path exactly as stored, provided it remains in uploads.
        $exact_candidate = realpath($upload_root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative_path));
        if ($this->is_safe_upload_file($exact_candidate, $upload_root)) {
            return $exact_candidate;
        }

        foreach ($directories as $directory) {
            $candidate = $this->find_case_insensitive_entry($directory, $file_name, false);
            if ($this->is_safe_upload_file($candidate, $upload_root)) {
                return $candidate;
            }
        }

        // Some legacy versions saved files in additional or renamed nested
        // folders. As a final fallback, search uploads by the stored filename.
        // Serve it only when there is exactly one match to avoid returning a
        // different customer's document when duplicate names exist.
        $legacy_match = $this->find_unique_upload_by_filename(
            $upload_root,
            $file_name
        );
        if ($this->is_safe_upload_file($legacy_match, $upload_root)) {
            return $legacy_match;
        }

        return false;
    }

    private function find_unique_upload_by_filename($upload_root, $file_name)
    {
        $matches = array();

        try {
            $directory = new RecursiveDirectoryIterator(
                $upload_root,
                FilesystemIterator::SKIP_DOTS
            );
            $iterator = new RecursiveIteratorIterator(
                $directory,
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $item) {
                if (!$item->isFile() || strcasecmp($item->getFilename(), $file_name) !== 0) {
                    continue;
                }

                $matches[] = $item->getPathname();
                if (count($matches) > 1) {
                    log_message(
                        'error',
                        'Ambiguous legacy upload filename: ' . $file_name
                    );
                    return false;
                }
            }
        } catch (UnexpectedValueException $e) {
            log_message(
                'error',
                'Unable to search legacy upload folders: ' . $e->getMessage()
            );
            return false;
        }

        return count($matches) === 1 ? $matches[0] : false;
    }

    private function find_case_insensitive_entry($directory, $name, $directory_only)
    {
        if (!is_dir($directory)) {
            return false;
        }

        $entries = scandir($directory);
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || strcasecmp($entry, $name) !== 0) {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            if (($directory_only && is_dir($path)) || (!$directory_only && is_file($path))) {
                return $path;
            }
        }

        return false;
    }

    private function is_safe_upload_file($path, $upload_root)
    {
        if (!$path || !is_file($path)) {
            return false;
        }

        $resolved = realpath($path);
        return $resolved !== false &&
            strpos($resolved, $upload_root . DIRECTORY_SEPARATOR) === 0;
    }

    public function create()
    {
        $data = array(
            'button' => 'Create',
            'action' => site_url('corporate_customers/create_act'),
	    'id' => set_value('id'),
	    'EntityName' => set_value('EntityName'),
	    'DateOfIncorporation' => set_value('DateOfIncorporation'),
	    'RegistrationNumber' => set_value('RegistrationNumber'),
            'entity_type' =>set_value('entity_type'),
            'company_certificate' => set_value('company_certificate'),
            'tax_id_doc'=>set_value('tax_id_doc'),
            'proof_physical_address'=>set_value('proof_physical_address'),
            'financial_statement'=>set_value('financial_statement'),
            'director_nrc_copies' => set_value('director_nrc_copies'),
            'articles_of_association' => set_value('articles_of_association'),
            'business_profile' => set_value('business_profile'),
            'pacra_printout' => set_value('pacra_printout'),

	    'ClientId' => set_value('ClientId'),
	    'TaxIdentificationNumber' => set_value('TaxIdentificationNumber'),
	    'Country' => set_value('Country'),
	    'Branch' => set_value('Branch'),
	    'Status' => set_value('Status'),
            'nature_of_business'=>set_value('nature_of_business'),
            'industry_sector'=>set_value('industry_sector'),
            'street'=>set_value('street'),
            'city_town'=>set_value('city_town'),
            'province'=>set_value('province'),
            'postal_code'=>set_value('postal_code'),
            'category'=>set_value('category'),
            'phone_number'=>set_value('corporate_phone'),
            'contact_email'=>set_value('contact_email'),
            'website'=>set_value('website'),
            'key_management_info' => set_value('key_management_info'),
            'business_info' => set_value('business_info'),
            'financial_year_end' => set_value('financial_year_end'),
            'casual_employees' => set_value('casual_employees'),
            'permanent_employees' => set_value('permanent_employees'),
	    //
            'title' => set_value('title'),
            'first_name' => set_value('first_name'),
            'last_name' => set_value('last_name'),
            'gender' => set_value('gender'),
            'approval_status' => set_value('approval_status', 'pending'), // Default to 'pending'
            'nationality' => set_value('nationality'),
            'email_address' => set_value('email_address'),
            'full_address' => set_value('full_address'),
            //
	    'LastUpdatedOn' => set_value('LastUpdatedOn'),
	    'CreatedOn' => set_value('CreatedOn'),

	);
        $menu_toggle['toggles'] = 55;
        $this->load->view('admin/header', $menu_toggle);
        $this->load->view('corporate_customers/corporate_customers_form',$data);
        $this->load->view('admin/footer');
    }




        public function create_action()
    {
//        $dd = $this->Individual_customers_model->count_it();
//        $d1 = $this->Corporate_customers_model->count_it();
//        $clientid = (2010000)+($dd+$d1+1);
//        $this->load->library('upload');//loading the library
//        $imagePath = realpath(APPPATH . '../uploads/');//this is your real path APPPATH means you are at the application folder
//
//        $this->_rules();
//
//        if ($this->form_validation->run() == FALSE) {
//            $this->create();
//        } else {
//            // Corporate customer data
//
//                $_FILES['userfile']['name']     = $_FILES['company_certificate']['name'];
//                $_FILES['userfile']['type']     = $_FILES['company_certificate']['type'];
//                $_FILES['userfile']['tmp_name'] = $_FILES['company_certificate']['tmp_name'];
//                $_FILES['userfile']['error']    = $_FILES['company_certificate']['error'];
//                $_FILES['userfile']['size']     = $_FILES['company_certificate']['size'];
//                //configuration for upload your images
//                $config = array(
//                    'file_name'     => rand(100,1000).$_FILES['userfile']['name'],
//                    'allowed_types' => '*',
//                    'max_size'      => 200000,
//                    'overwrite'     => FALSE,
//                    'upload_path'
//                    =>$imagePath
//                );
//                $this->upload->initialize($config);
//
//                if (!$this->upload->do_upload())
//                {
//                    $error = array('error' => $this->upload->display_errors());
//                    $carImages[] = array(
//                        'errors'=> $error
//                    );
//                }
//                else
//                {
//
//                    $filename = $this->upload->data();
//
//                    $company_certificatefile=str_replace(' ', '_', $config['file_name']);;
//
//
//                }
//                //file 2
//            $_FILES['userfile']['name']     = $_FILES['proof_physical_address']['name'];
//            $_FILES['userfile']['type']     = $_FILES['proof_physical_address']['type'];
//            $_FILES['userfile']['tmp_name'] = $_FILES['proof_physical_address']['tmp_name'];
//            $_FILES['userfile']['error']    = $_FILES['proof_physical_address']['error'];
//            $_FILES['userfile']['size']     = $_FILES['proof_physical_address']['size'];
//            //configuration for upload your images
//            $config = array(
//                'file_name'     => rand(100,1000).$_FILES['userfile']['name'],
//                'allowed_types' => '*',
//                'max_size'      => 200000,
//                'overwrite'     => FALSE,
//                'upload_path'
//                =>$imagePath
//            );
//            $this->upload->initialize($config);
//
//            if (!$this->upload->do_upload())
//            {
//                $error = array('error' => $this->upload->display_errors());
//                $carImages[] = array(
//                    'errors'=> $error
//                );
//            }
//            else
//            {
//
//                $filename = $this->upload->data();
//
//                $proof_physical_addressfile=str_replace(' ', '_', $config['file_name']);;
//
//
//            }
//            // file 3
//
//            $_FILES['userfile']['name']     = $_FILES['financial_statement']['name'];
//            $_FILES['userfile']['type']     = $_FILES['financial_statement']['type'];
//            $_FILES['userfile']['tmp_name'] = $_FILES['financial_statement']['tmp_name'];
//            $_FILES['userfile']['error']    = $_FILES['financial_statement']['error'];
//            $_FILES['userfile']['size']     = $_FILES['financial_statement']['size'];
//            //configuration for upload your images
//            $config = array(
//                'file_name'     => rand(100,1000).$_FILES['userfile']['name'],
//                'allowed_types' => '*',
//                'max_size'      => 200000,
//                'overwrite'     => FALSE,
//                'upload_path'
//                =>$imagePath
//            );
//            $this->upload->initialize($config);
//
//            if (!$this->upload->do_upload())
//            {
//                $error = array('error' => $this->upload->display_errors());
//                $carImages[] = array(
//                    'errors'=> $error
//                );
//            }
//            else
//            {
//
//                $filename = $this->upload->data();
//
//                $financial_statementfile=str_replace(' ', '_', $config['file_name']);;
//
//
//            }
//
//            //file 4
//            $_FILES['userfile']['name']     = $_FILES['tax_id_doc']['name'];
//            $_FILES['userfile']['type']     = $_FILES['tax_id_doc']['type'];
//            $_FILES['userfile']['tmp_name'] = $_FILES['tax_id_doc']['tmp_name'];
//            $_FILES['userfile']['error']    = $_FILES['tax_id_doc']['error'];
//            $_FILES['userfile']['size']     = $_FILES['tax_id_doc']['size'];
//            //configuration for upload your files
//            $config = array(
//                'file_name'     => rand(100,1000).$_FILES['userfile']['name'],
//                'allowed_types' => '*',
//                'max_size'      => 200000,
//                'overwrite'     => FALSE,
//                'upload_path'
//                =>$imagePath
//            );
//            $this->upload->initialize($config);
//
//            if (!$this->upload->do_upload())
//            {
//                $error = array('error' => $this->upload->display_errors());
//                $carImages[] = array(
//                    'errors'=> $error
//                );
//            }
//            else
//            {
//
//                $filename = $this->upload->data();
//
//                $tax_id_docfile=str_replace(' ', '_', $config['file_name']);;
//
//
//            }
//
//
//            $data = array(
//                'EntityName' => $this->input->post('EntityName',TRUE),
//                'DateOfIncorporation' => $this->input->post('DateOfIncorporation',TRUE),
//                'RegistrationNumber' => $this->input->post('RegistrationNumber',TRUE),
//                'entity_type' => $this->input->post('entity_type', True),
//                'ClientId' => $clientid,
//                'TaxIdentificationNumber' => $this->input->post('TaxIdentificationNumber',TRUE),
//                'Country' => $this->input->post('Country',TRUE),
//                'Branch' => $this->input->post('Branch',TRUE),
//                'nature_of_business' => $this->input->post('nature_of_business',TRUE),
//                'industry_sector' => $this->input->post('industry_sector',TRUE),
//                'street' => $this->input->post('street',TRUE),
//                'category' => $this->input->post('category',TRUE),
//                'phone_number' => $this->input->post('corporate_phone',TRUE),
//                'city_town' => $this->input->post('city_town',TRUE),
//                'contact_email' => $this->input->post('contact_email',TRUE),
//                'website' => $this->input->post('website',TRUE),
//                'company_certificate' =>  $company_certificatefile,
//                'tax_id_doc'=>$tax_id_docfile,
//                'proof_physical_address'=>$proof_physical_addressfile,
//                'financial_statement'=> $financial_statementfile,
//                'added_by' => $this->session->userdata('user_id')
//            );
//
//            $insert_id = $this->Corporate_customers_model->insert($data);

            $number_of_collateral = count($_FILES['collateralfiles']['name']);
            print_r($number_of_collateral);
            exit();

            for ($i = 0; $i <  $number_of_collateral; $i++) {
                $_FILES['userfile']['name']     = $_FILES['collateralfiles']['name'][$i];
                $_FILES['userfile']['type']     = $_FILES['collateralfiles']['type'][$i];
                $_FILES['userfile']['tmp_name'] = $_FILES['collateralfiles']['tmp_name'][$i];
                $_FILES['userfile']['error']    = $_FILES['collateralfiles']['error'][$i];
                $_FILES['userfile']['size']     = $_FILES['collateralfiles']['size'][$i];
                //configuration for upload your images
                $config = array(
                    'file_name'     => rand(100,1000).$_FILES['userfile']['name'],
                    'allowed_types' => '*',
                    'max_size'      => self::MAX_UPLOAD_SIZE_KB,
                    'overwrite'     => FALSE,
                    'upload_path'
                    =>$imagePath
                );
                $this->upload->initialize($config);
                $errCount = 0;//counting errrs
                if (!$this->upload->do_upload())
                {
                    $error = array('error' => $this->upload->display_errors());
                    $carImages[] = array(
                        'errors'=> $error
                    );//saving arrors in the array
                }
                else
                {

                    $filename = $this->upload->data();




                    $data = array(
                        'collateral_loan_id' => $result,
                        'collateral_name' => $coname[$i],
                        'collateral_type' => $type[$i],
                        'collateral_serial' => $serial[$i],
                        'collateral_value' => $cvalue[$i],
                        'collateral_file' => $config['file_name'],
                        'collateral_desc' => $desc[$i],

                    );

                   // $this->Loan_files_model->insert_collateral($data);

                }//if file uploaded

            }
            $shareholders = $this->input->post('shareholders', TRUE);
            print_r($shareholders);
            exit();

            if (!empty($shareholders)) {
                foreach ($shareholders as $index => $shareholder) {
                    $data = array(
                        'title' => $shareholder['title'],
                        'first_name' => $shareholder['first_name'],
                        'last_name' => $shareholder['last_name'],
                        'gender' => $shareholder['gender'],
                        'nationality' => $shareholder['nationality'],
                        'phone_number' => $shareholder['phone_number'],
                        'email_address' => $shareholder['email_address'],
                        'full_address' => $shareholder['full_address'],
                        'ownership_percentage' => $shareholder['ownership_percentage'],
                        'IDType' => $shareholder['IDType']
                    );

                    // Handle file upload for each shareholder
                    if (!empty($_FILES['shareholders']['name'][$index]['Identificationfiles'])) {
                        $config['upload_path'] = './uploads/';
                        $config['allowed_types'] = 'gif|jpg|jpeg|png|pdf';
                        $config['max_size'] = self::MAX_UPLOAD_SIZE_KB; // 100 MB per file

                        $this->load->library('upload', $config);
                        $_FILES['file']['name'] = $_FILES['shareholders']['name'][$index]['Identificationfiles'];
                        $_FILES['file']['type'] = $_FILES['shareholders']['type'][$index]['Identificationfiles'];
                        $_FILES['file']['tmp_name'] = $_FILES['shareholders']['tmp_name'][$index]['Identificationfiles'];
                        $_FILES['file']['error'] = $_FILES['shareholders']['error'][$index]['Identificationfiles'];
                        $_FILES['file']['size'] = $_FILES['shareholders']['size'][$index]['Identificationfiles'];

                        if ($this->upload->do_upload('file')) {
                            $uploadData = $this->upload->data();
                            $data['identification_document'] = $uploadData['file_name'];
                        }
                    }

                    // Insert or update shareholder data
                    // $this->shareholder_model->save($data);
                }
            }

            // Handle shareholders data
            $titles = $this->input->post('title', TRUE);
            $first_names = $this->input->post('first_name', TRUE);
            $last_names = $this->input->post('last_name', TRUE);
            $genders = $this->input->post('gender', TRUE);
            $nationalities = $this->input->post('nationality', TRUE);
            $phone_numbers = $this->input->post('phone_number', TRUE);
            $email_addresses = $this->input->post('email_address', TRUE);
            $full_addresses = $this->input->post('full_address', TRUE);
            $ownership_percentages = $this->input->post('ownership_percentage', TRUE);
            $IDType = $this->input->post('IDType', TRUE);
            $idnumbers = $this->input->post('idnumber', TRUE);
            //$Identificationfiles = $this->input->post('Identificationfiles', TRUE);

            // Process each shareholder


            if (!empty($titles)) {


                for ($i = 0; $i < count($titles); $i++) {
                    // Initialize ID file variable
                    $idfile = null;

                    // Handle file upload if a file was provided
                    if (isset($_FILES['Identificationfiles']['name'][$i]) && !empty($_FILES['Identificationfiles']['name'][$i])) {
                        // Prepare the file data for this iteration
                        $_FILES['userfile']['name']     = $_FILES['Identificationfiles']['name'][$i];
                        $_FILES['userfile']['type']     = $_FILES['Identificationfiles']['type'][$i];
                        $_FILES['userfile']['tmp_name'] = $_FILES['Identificationfiles']['tmp_name'][$i];
                        $_FILES['userfile']['error']    = $_FILES['Identificationfiles']['error'][$i];
                        $_FILES['userfile']['size']     = $_FILES['Identificationfiles']['size'][$i];

                        // Configuration for upload
                        $config = array(
                            'file_name'     => uniqid() . '_' . str_replace(' ', '_', $_FILES['userfile']['name']),
                            'allowed_types' => '*',
                            'max_size'      => self::MAX_UPLOAD_SIZE_KB,
                            'overwrite'     => FALSE,
                            'upload_path'   => $imagePath
                        );

                        $this->upload->initialize($config);

                        if (!$this->upload->do_upload('userfile')) {
                            $error = $this->upload->display_errors();
                            log_message('error', 'File upload failed: ' . $error);
                        } else {
                            $upload_data = $this->upload->data();
                            $idfile = $config['file_name'];
                        }
                    }

                    // Prepare shareholder data
                    $shareholder_data = array(
                        'title'         => $titles[$i],
                        'first_name'    => $first_names[$i],
                        'last_name'     => $last_names[$i],
                        'gender'        => $genders[$i],
                        'nationality'   => $nationalities[$i],
                        'phone_number'  => $phone_numbers[$i],
                        'email_address' => $email_addresses[$i],
                        'full_address'  => $full_addresses[$i],
                        'added_by'      => $this->session->userdata('user_id'),
                        'idtype'        => $IDType[$i],
                        'idnumber'      => isset($idnumbers[$i]) ? $idnumbers[$i] : '',
                        'idfile'        => $idfile
                    );

                    // Insert shareholder and get the ID
                    $shareholder_id = $this->Shareholders_model->insert($shareholder_data);

                    // Create corporate-shareholder relationship if shareholder was inserted successfully
                    if ($shareholder_id) {
                        $corporate_shareholder_data = array(
                            'corporate_id'      => $insert_id,
                            'shareholder_id'    => $shareholder_id,
                            'percentage_value'  => $ownership_percentages[$i]
                        );

                        $this->Corporate_shareholders_model->insert($corporate_shareholder_data);
                    }
                }
            }

            // Log the activity
            $logger = array(
                'user_id' => $this->session->userdata('user_id'),
                'activity' => 'Register corporate customer '.$data['EntityName'],
                'activity_cate' => 'corporate_customer_registration',
            );
            log_activity($logger);

            // Create account
            $at = get_all_by_id('account','account_type','1');
            $ct = 1;
            foreach ($at as $cc){
                $ct ++;
            }
            $account = 300000+$ct.rand(0,9999);
            $account_data = array(
                'client_id' => $insert_id,
                'account_number' => $account,
                'balance' => 0,
                'account_type' => 1,
                'account_type_product' => 2,
                'added_by' => $this->session->userdata('user_id'),
            );

            $this->Account_model->insert($account_data);
            $this->toaster->success('Success, Corporate customer was created pending approval');

            redirect(site_url('corporate_customers'));
        //}
    }

    public function update($id)
    {
        $row = $this->Corporate_customers_model->get_by_id($id);

        if ($row) {
            $data = array(
                'button' => 'Update',
                'action' => site_url('corporate_customers/update_action'),
		'id' => set_value('id', $row->id),
		'EntityName' => set_value('EntityName', $row->EntityName),
		'DateOfIncorporation' => set_value('DateOfIncorporation', $row->DateOfIncorporation),
		'RegistrationNumber' => set_value('RegistrationNumber', $row->RegistrationNumber),
                'entity_type' =>set_value('entity_type',  $row->entity_type),
                'category' => set_value('category', $row->category),
		'ClientId' => set_value('ClientId', $row->ClientId),
		'TaxIdentificationNumber' => set_value('TaxIdentificationNumber', $row->TaxIdentificationNumber),
		'Country' => set_value('Country', $row->Country),
		'Branch' => set_value('Branch', $row->Branch),
                'province' => set_value('province', $row->province),
                'nature_of_business' => set_value('nature_of_business',$row->nature_of_business),
                'industry_sector' => set_value('industry_sector',$row->industry_sector),
                'street' => set_value('street',$row->street),
                'postal_code' => set_value('postal_code',$row->postal_code),
                // phone_number[] belongs to shareholders, so set_value('phone_number')
                // can return an array after validation. Use the corporate input instead.
                'phone_number' => $this->input->post('phone_number_input', TRUE) !== NULL
                    ? $this->input->post('phone_number_input', TRUE)
                    : $row->phone_number,
                'city_town' => set_value('city_town',$row->city_town),
                'contact_email' =>set_value('contact_email', $row->contact_email),
                'website' => set_value('website',$row->website),
				'company_certificate' => set_value('company_certificate', $row->company_certificate),
                'tax_id_doc'=>set_value('tax_id_doc', $row->tax_id_doc),
                'proof_physical_address'=>set_value('proof_physical_address',  $row->proof_physical_address),
                'financial_statement'=>set_value('financial_statement',  $row->financial_statement),
                'director_nrc_copies' => set_value('director_nrc_copies', $row->director_nrc_copies),
                'articles_of_association' => set_value('articles_of_association', $row->articles_of_association),
                'business_profile' => set_value('business_profile', $row->business_profile),
                'pacra_printout' => set_value('pacra_printout', $row->pacra_printout),
                'key_management_info' => set_value('key_management_info', $row->key_management_info),
                'business_info' => set_value('business_info', $row->business_info),
                'financial_year_end' => set_value('financial_year_end', $row->financial_year_end),
                'casual_employees' => set_value('casual_employees', $row->casual_employees),
                'permanent_employees' => set_value('permanent_employees', $row->permanent_employees),

	    );
            $menu_toggle['toggles'] = 55;
            $this->load->view('admin/header', $menu_toggle);
            $this->load->view('corporate_customers/corporate_edit',$data);
            $this->load->view('admin/footer');
        } else {
            $this->session->set_flashdata('message', 'Record Not Found');
            redirect(site_url('corporate_customers'));
        }
    }


    private function upload_additional_corporate_documents($imagePath, $existing = array(), $store_full_path = false)
    {
        $labels = array(
            'director_nrc_copies' => 'Copies of NRCs for the Directors',
            'articles_of_association' => 'Articles of Association',
            'business_profile' => 'Business Profile',
            'pacra_printout' => 'PACRA Printout',
        );
        $files = array_merge(array_fill_keys(array_keys($labels), null), $existing);
        $errors = array();

        foreach ($labels as $field => $label) {
            if (empty($_FILES[$field]['name'])) {
                continue;
            }
            $this->upload->initialize(array(
                'upload_path' => $imagePath,
                'allowed_types' => 'pdf|doc|docx|jpg|jpeg|png',
                'max_size' => self::MAX_UPLOAD_SIZE_KB,
                'remove_spaces' => TRUE,
                'overwrite' => FALSE,
                'file_name' => $field . '_' . time(),
            ));
            if (!$this->upload->do_upload($field)) {
                $errors[] = $label . ': ' . $this->upload->display_errors('', '');
                continue;
            }
            $uploaded = $this->upload->data();
            $files[$field] = $store_full_path
                ? 'uploads/' . $this->input->post('EntityName', TRUE) . '/' . $uploaded['file_name']
                : $uploaded['file_name'];
        }

        return array('files' => $files, 'errors' => $errors);
    }

    public  function create_act()
    {
        $dd = $this->Individual_customers_model->count_it();
        $d1 = $this->Corporate_customers_model->count_it();
        $clientid = (2010000) + ($dd + $d1 + 1);
        $this->load->library('upload');//loading the library
        $imagePath = APPPATH . '../uploads/'.$this->input->post('EntityName', TRUE);

        // Create directory if it doesn't exist
        if (!is_dir($imagePath)) {
            mkdir($imagePath, 0777, true);
        }

        // Combine phone country code with phone number
        $phone_country_code = $this->input->post('phone_country_code', TRUE);
        $phone_number_input = $this->input->post('phone_number_input', TRUE);
        $full_phone_number = $phone_country_code . $phone_number_input;
        $_POST['corporate_phone'] = $full_phone_number;

        $this->_rules();

        if ($this->form_validation->run() == FALSE) {
            $this->create();
        }
        else {
            // Initialize file variables
            $company_certificatefile = null;
            $proof_physical_addressfile = null;
            $financial_statementfile = null;
            $tax_id_docfile = null;

            // File 1 - Company Certificate (Optional)
            if (!empty($_FILES['company_certificate']['name'])) {
                $_FILES['userfile']['name'] = $_FILES['company_certificate']['name'];
                $_FILES['userfile']['type'] = $_FILES['company_certificate']['type'];
                $_FILES['userfile']['tmp_name'] = $_FILES['company_certificate']['tmp_name'];
                $_FILES['userfile']['error'] = $_FILES['company_certificate']['error'];
                $_FILES['userfile']['size'] = $_FILES['company_certificate']['size'];

                $config = array(
                    'file_name' => rand(100, 1000) . $_FILES['userfile']['name'],
                    'allowed_types' => '*',
                    'max_size' => self::MAX_UPLOAD_SIZE_KB,
                    'overwrite' => FALSE,
                    'upload_path' => $imagePath
                );
                $this->upload->initialize($config);

                if ($this->upload->do_upload()) {
                    $file1 = $this->upload->data();
                    $company_certificatefile = $file1['file_name'];
                }
            }

            // File 2 - Proof of Physical Address (Optional)
            if (!empty($_FILES['proof_physical_address']['name'])) {
                $_FILES['userfile']['name'] = $_FILES['proof_physical_address']['name'];
                $_FILES['userfile']['type'] = $_FILES['proof_physical_address']['type'];
                $_FILES['userfile']['tmp_name'] = $_FILES['proof_physical_address']['tmp_name'];
                $_FILES['userfile']['error'] = $_FILES['proof_physical_address']['error'];
                $_FILES['userfile']['size'] = $_FILES['proof_physical_address']['size'];

                $config = array(
                    'file_name' => rand(100, 1000) . $_FILES['userfile']['name'],
                    'allowed_types' => '*',
                    'max_size' => self::MAX_UPLOAD_SIZE_KB,
                    'overwrite' => FALSE,
                    'upload_path' => $imagePath
                );
                $this->upload->initialize($config);

                if ($this->upload->do_upload()) {
                    $file2 = $this->upload->data();
                    $proof_physical_addressfile = $file2['file_name'];
                }
            }

            // File 3 - Financial Statement (Optional)
            if (!empty($_FILES['financial_statement']['name'])) {
                $_FILES['userfile']['name'] = $_FILES['financial_statement']['name'];
                $_FILES['userfile']['type'] = $_FILES['financial_statement']['type'];
                $_FILES['userfile']['tmp_name'] = $_FILES['financial_statement']['tmp_name'];
                $_FILES['userfile']['error'] = $_FILES['financial_statement']['error'];
                $_FILES['userfile']['size'] = $_FILES['financial_statement']['size'];

                $config = array(
                    'file_name' => rand(100, 1000) . $_FILES['userfile']['name'],
                    'allowed_types' => '*',
                    'max_size' => self::MAX_UPLOAD_SIZE_KB,
                    'overwrite' => FALSE,
                    'upload_path' => $imagePath
                );
                $this->upload->initialize($config);

                if ($this->upload->do_upload()) {
                    $file3 = $this->upload->data();
                    $financial_statementfile = $file3['file_name'];
                }
            }

            // File 4 - Tax ID Document (Optional)
            if (!empty($_FILES['tax_id_doc']['name'])) {
                $_FILES['userfile']['name'] = $_FILES['tax_id_doc']['name'];
                $_FILES['userfile']['type'] = $_FILES['tax_id_doc']['type'];
                $_FILES['userfile']['tmp_name'] = $_FILES['tax_id_doc']['tmp_name'];
                $_FILES['userfile']['error'] = $_FILES['tax_id_doc']['error'];
                $_FILES['userfile']['size'] = $_FILES['tax_id_doc']['size'];

                $config = array(
                    'file_name' => rand(100, 1000) . $_FILES['userfile']['name'],
                    'allowed_types' => '*',
                    'max_size' => self::MAX_UPLOAD_SIZE_KB,
                    'overwrite' => FALSE,
                    'upload_path' => $imagePath
                );
                $this->upload->initialize($config);

                if ($this->upload->do_upload()) {
                    $file4 = $this->upload->data();
                    $tax_id_docfile = $file4['file_name'];
                }
            }

            $additional_documents = $this->upload_additional_corporate_documents($imagePath);
            if (!empty($additional_documents['errors'])) {
                $this->toaster->error(implode(' ', $additional_documents['errors']));
                $this->create();
                return;
            }

            $data = array(
                'EntityName' => $this->input->post('EntityName', TRUE),
                'approval_status' => 'Not Approved',
                'DateOfIncorporation' => $this->input->post('DateOfIncorporation', TRUE),
                'RegistrationNumber' => $this->input->post('RegistrationNumber', TRUE),
                'entity_type' => $this->input->post('entity_type', True),
                'ClientId' => $clientid,
                'TaxIdentificationNumber' => $this->input->post('TaxIdentificationNumber', TRUE),
                'Country' => $this->input->post('Country', TRUE),
                'Branch' => $this->input->post('Branch', TRUE),
                'nature_of_business' => $this->input->post('nature_of_business', TRUE),
                'industry_sector' => $this->input->post('industry_sector', TRUE),
                'street' => $this->input->post('street', TRUE),
                'category' => $this->input->post('category', TRUE),
                'phone_number' => $full_phone_number,
                'city_town' => $this->input->post('city_town', TRUE),
                'province' => $this->input->post('province', TRUE),
                'contact_email' => $this->input->post('contact_email', TRUE),
                'website' => $this->input->post('website', TRUE),
                'key_management_info' => $this->input->post('key_management_info', TRUE),
                'business_info' => $this->input->post('business_info', TRUE),
                'financial_year_end' => $this->input->post('financial_year_end', TRUE) ?: null,
                'casual_employees' => $this->input->post('casual_employees', TRUE) ?: 0,
                'permanent_employees' => $this->input->post('permanent_employees', TRUE) ?: 0,
                'company_certificate' => $company_certificatefile,
                'tax_id_doc' => $tax_id_docfile,
                'proof_physical_address' => $proof_physical_addressfile,
                'financial_statement' => $financial_statementfile,
                'director_nrc_copies' => $additional_documents['files']['director_nrc_copies'],
                'articles_of_association' => $additional_documents['files']['articles_of_association'],
                'business_profile' => $additional_documents['files']['business_profile'],
                'pacra_printout' => $additional_documents['files']['pacra_printout'],
                'added_by' => $this->session->userdata('user_id')
            );

            $insert_id = $this->Corporate_customers_model->insert($data);
            if (!$insert_id) {
                $this->toaster->error('Corporate customer could not be saved. Please check the details and try again.');
                $this->create();
                return;
            }

            log_activity(array('user_id'=>$this->session->userdata('user_id'),
                'activity'=>'Registered corporate customer ' . $data['EntityName'] . ' (#' . $insert_id . ')',
                'activity_cate'=>'customer_registration',
                'new_data'=>array('customer_id'=>$insert_id, 'name'=>$data['EntityName'], 'category'=>$data['category'], 'approval_status'=>'Not Approved')));

            // Create folder and file library entries only if files were uploaded
            $folder_data = [
                'folder_name' => $data['EntityName'],
                'parent_folder_id' => 12,
                'owner_id' => $insert_id,
                'is_public' => 1,
                'date_created' => date('Y-m-d H:i:s'),
                'date_modified' => date('Y-m-d H:i:s'),
                'description' => 'Corporate Customer folder'
            ];

            $folder_id = $this->File_folders_model->insert($folder_data);
            $folder_data_corporate_files = [
                'folder_name' => $data['EntityName']." Corporate files",
                'parent_folder_id' => $folder_id,
                'owner_id' => $insert_id,
                'is_public' => 1,
                'date_created' => date('Y-m-d H:i:s'),
                'date_modified' => date('Y-m-d H:i:s'),
                'description' => 'Corporate files folder'
            ];

            $folder_id_corporate_files = $this->File_folders_model->insert($folder_data_corporate_files);

            // Only create file library entries if files were uploaded
            if ($company_certificatefile && isset($file1)) {
                $insert_data1 = [
                    'owner_type' => 'customer',
                    'owner_id' => $insert_id,
                    'file_category' =>' kyc_data',
                    'file_type' => $file1['file_type'] ,
                    'file_name' => $file1['file_name'],
                    'file_path' => "uploads/".$data['EntityName']."/".$file1['file_name'],
                    'file_size' => $file1['file_size'],
                    'is_public' => 1,
                    'date_added' => date('Y-m-d H:i:s'),
                    'date_modified' => date('Y-m-d H:i:s'),
                    'added_by' => $this->session->userdata('user_id'),
                    'description' => "Corporate certificate",
                    'tags' => ""
                ];

                $file1_id = $this->File_library_model->insert($insert_data1);
                if ($folder_id) {
                    $this->File_folder_mapping_model->insert([
                        'file_id' => $file1_id,
                        'folder_id' => $folder_id_corporate_files,
                        'date_added' => date('Y-m-d H:i:s')
                    ]);
                }
            }

            // Similar pattern for other files...
            if ($proof_physical_addressfile && isset($file2)) {
                $insert_data2 = [
                    'owner_type' => 'customer',
                    'owner_id' => $insert_id,
                    'file_category' =>' kyc_data',
                    'file_type' => $file2['file_type'] ,
                    'file_name' => $file2['file_name'],
                    'file_path' => "uploads/".$data['EntityName']."/".$file2['file_name'],
                    'file_size' => $file2['file_size'],
                    'is_public' => 1,
                    'date_added' => date('Y-m-d H:i:s'),
                    'date_modified' => date('Y-m-d H:i:s'),
                    'added_by' => $this->session->userdata('user_id'),
                    'description' => "Proof of address",
                    'tags' => ""
                ];

                $file2_id = $this->File_library_model->insert($insert_data2);
                if ($folder_id) {
                    $this->File_folder_mapping_model->insert([
                        'file_id' => $file2_id,
                        'folder_id' => $folder_id_corporate_files,
                        'date_added' => date('Y-m-d H:i:s')
                    ]);
                }
            }

            if ($financial_statementfile && isset($file3)) {
                $insert_data3 = [
                    'owner_type' => 'customer',
                    'owner_id' => $insert_id,
                    'file_category' =>' kyc_data',
                    'file_type' => $file3['file_type'] ,
                    'file_name' => $file3['file_name'],
                    'file_path' => "uploads/".$data['EntityName']."/".$file3['file_name'],
                    'file_size' => $file3['file_size'],
                    'is_public' => 1,
                    'date_added' => date('Y-m-d H:i:s'),
                    'date_modified' => date('Y-m-d H:i:s'),
                    'added_by' => $this->session->userdata('user_id'),
                    'description' => "Financial statement",
                    'tags' => ""
                ];

                $file3_id = $this->File_library_model->insert($insert_data3);
                if ($folder_id) {
                    $this->File_folder_mapping_model->insert([
                        'file_id' => $file3_id,
                        'folder_id' => $folder_id_corporate_files,
                        'date_added' => date('Y-m-d H:i:s')
                    ]);
                }
            }

            if ($tax_id_docfile && isset($file4)) {
                $insert_data4 = [
                    'owner_type' => 'customer',
                    'owner_id' => $insert_id,
                    'file_category' =>' kyc_data',
                    'file_type' => $file4['file_type'] ,
                    'file_name' => $file4['file_name'],
                    'file_path' => "uploads/".$data['EntityName']."/".$file4['file_name'],
                    'file_size' => $file4['file_size'],
                    'is_public' => 1,
                    'date_added' => date('Y-m-d H:i:s'),
                    'date_modified' => date('Y-m-d H:i:s'),
                    'added_by' => $this->session->userdata('user_id'),
                    'description' => "Tax document",
                    'tags' => ""
                ];

                $file4_id = $this->File_library_model->insert($insert_data4);
                if ($folder_id) {
                    $this->File_folder_mapping_model->insert([
                        'file_id' => $file4_id,
                        'folder_id' => $folder_id_corporate_files,
                        'date_added' => date('Y-m-d H:i:s')
                    ]);
                }
            }

            // Shareholder handling code...
            $folder_data_corporate_shareholders_files = [
                'folder_name' => $data['EntityName']." Shareholders files",
                'parent_folder_id' => $folder_id,
                'owner_id' => $insert_id,
                'is_public' => 1,
                'date_created' => date('Y-m-d H:i:s'),
                'date_modified' => date('Y-m-d H:i:s'),
                'description' => 'Corporate shareholders files folder'
            ];

            $folder_id_corporate_shareholder_files = $this->File_folders_model->insert($folder_data_corporate_shareholders_files);

            $titles = $this->input->post('title');
            $first_names = $this->input->post('first_name');
            $last_names = $this->input->post('last_name');
            $genders = $this->input->post('gender');
            $nationalities = $this->input->post('nationality');
            $phone_numbers = $this->input->post('phone_number');
            $email_addresses = $this->input->post('email_address');
            $full_addresses = $this->input->post('full_address');
            $idtypes = $this->input->post('idtype');
            $idnumbers = $this->input->post('idnumber');
            $percentage_values = $this->input->post('percentage_value');
            $idfiles = $_FILES['idfile'] ?? array('name'=>array());

            if (is_array($first_names) && !empty($first_names) && !empty($first_names[0])) {
                $data1 = [];
                for ($i = 0; $i < count($titles); $i++) {
                    $filename = null;

                    // Make shareholder file upload optional too
                    if (!empty($idfiles['name'][$i])) {
                        $_FILES['file']['name'] = $idfiles['name'][$i];
                        $_FILES['file']['type'] = $idfiles['type'][$i];
                        $_FILES['file']['tmp_name'] = $idfiles['tmp_name'][$i];
                        $_FILES['file']['error'] = $idfiles['error'][$i];
                        $_FILES['file']['size'] = $idfiles['size'][$i];

                        $config['upload_path'] = $imagePath;
                        $config['allowed_types'] = 'jpg|png|pdf';
                        $config['max_size'] = self::MAX_UPLOAD_SIZE_KB;
                        $config['file_name'] = time() . '_' . $_FILES['file']['name'];

                        $this->load->library('upload', $config);

                        if ($this->upload->do_upload('file')) {
                            $filename = $this->upload->data('file_name');

                            // Only create file library entry if file was uploaded
                            $insert_data = [
                                'owner_type' => 'corporate',
                                'owner_id' => $insert_id,
                                'file_category' => 'kyc_data',
                                'file_type' => $_FILES['file']['type'],
                                'file_name' => $filename,
                                'file_path' => "uploads/".$data['EntityName']."/".$filename,
                                'file_size' =>  $_FILES['file']['size'],
                                'is_public' => 1,
                                'date_added' => date('Y-m-d H:i:s'),
                                'date_modified' => date('Y-m-d H:i:s'),
                                'added_by' => $this->session->userdata('user_id'),
                                'description' => "Shareholder ID file",
                                'tags' => ""
                            ];

                            $file_id = $this->File_library_model->insert($insert_data);

                            if ($folder_id) {
                                $this->File_folder_mapping_model->insert([
                                    'file_id' => $file_id,
                                    'folder_id' => $folder_id_corporate_shareholder_files,
                                    'date_added' => date('Y-m-d H:i:s')
                                ]);
                            }
                        }
                    }

                    $data1[] = [
                        'title' => $titles[$i],
                        'first_name' => $first_names[$i],
                        'last_name' => $last_names[$i],
                        'gender' => $genders[$i],
                        'nationality' => $nationalities[$i],
                        'phone_number' => $phone_numbers[$i],
                        'email_address' => $email_addresses[$i],
                        'full_address' => $full_addresses[$i],
                        'idtype' => $idtypes[$i],
                        'idnumber' => isset($idnumbers[$i]) ? $idnumbers[$i] : '',
                        'idfile' => $filename,
                        'added_by' => $this->session->userdata('user_id'),
                    ];
                }

                $shareholder_ids = $this->Shareholders_model->insert_batch($data1);

                if (count($shareholder_ids) === count($percentage_values)) {
                    for ($i = 0; $i < count($shareholder_ids); $i++) {
                        $corporate_shareholder = array(
                            'corporate_id' => $insert_id,
                            'shareholder_id' => $shareholder_ids[$i],
                            'percentage_value' => $percentage_values[$i],
                        );
                        $this->Corporate_shareholders_model->insert($corporate_shareholder);
                    }
                }

                $this->session->set_flashdata('success', 'Corporate customer added successfully!');
                redirect(site_url('corporate_customers'));
            }
            else {
                $this->session->set_flashdata('success', 'Corporate customer added successfully!');
                redirect(site_url('corporate_customers'));
            }
        }
    }
    public function update_action()
    {
        $corporate_id = $this->input->post('id', TRUE);
        $this->load->library('upload');

        // Get existing corporate customer data
        $existing_customer = $this->Corporate_customers_model->get_by_id($corporate_id);
        $imagePath = APPPATH . '../uploads/'.$this->input->post('EntityName', TRUE);

        // Create directory if it doesn't exist
        if (!is_dir($imagePath)) {
            mkdir($imagePath, 0777, true);
        }

        // Combine phone country code with phone number
        $phone_country_code = $this->input->post('phone_country_code', TRUE);
        $phone_number_input = $this->input->post('phone_number_input', TRUE);
        $full_phone_number = $phone_country_code . $phone_number_input;
        $_POST['corporate_phone'] = $full_phone_number;

        $this->_rules();

        if ($this->form_validation->run() == FALSE) {
            $this->update($corporate_id);
        } else {
            // Handle file uploads
            $company_certificatefile = $existing_customer->company_certificate;
            $proof_physical_addressfile = $existing_customer->proof_physical_address;
            $financial_statementfile = $existing_customer->financial_statement;
            $tax_id_docfile = $existing_customer->tax_id_doc;
            $existing_additional_documents = array(
                'director_nrc_copies' => $existing_customer->director_nrc_copies,
                'articles_of_association' => $existing_customer->articles_of_association,
                'business_profile' => $existing_customer->business_profile,
                'pacra_printout' => $existing_customer->pacra_printout,
            );

            // Every KYC field must receive a complete upload configuration. Previously
            // these settings were only populated when company_certificate was selected,
            // so uploading any of the other fields by itself failed silently.
            $base_upload_config = array(
                'upload_path' => $imagePath,
                'allowed_types' => 'pdf|doc|docx|jpg|jpeg|png',
                'max_size' => self::MAX_UPLOAD_SIZE_KB,
                'remove_spaces' => TRUE,
            );
            $upload_errors = array();

            // Company Certificate Upload
            if (!empty($_FILES['company_certificate']['name'])) {
                $config = $base_upload_config;
                $config['file_name'] = 'company_certificate_' . time();

                $this->upload->initialize($config);

                if ($this->upload->do_upload('company_certificate')) {
                    $upload_data = $this->upload->data();
                    $company_certificatefile = 'uploads/'.$this->input->post('EntityName', TRUE).'/'.$upload_data['file_name'];
                } else {
                    $upload_errors[] = 'Company certificate: '.$this->upload->display_errors('', '');
                }
            }

            // Proof of Physical Address Upload
            if (!empty($_FILES['proof_physical_address']['name'])) {
                $config = $base_upload_config;
                $config['file_name'] = 'proof_physical_address_' . time();
                $this->upload->initialize($config);

                if ($this->upload->do_upload('proof_physical_address')) {
                    $upload_data = $this->upload->data();
                    $proof_physical_addressfile = 'uploads/'.$this->input->post('EntityName', TRUE).'/'.$upload_data['file_name'];
                } else {
                    $upload_errors[] = 'Proof of physical address: '.$this->upload->display_errors('', '');
                }
            }

            // Financial Statement Upload
            if (!empty($_FILES['financial_statement']['name'])) {
                $config = $base_upload_config;
                $config['file_name'] = 'financial_statement_' . time();
                $this->upload->initialize($config);

                if ($this->upload->do_upload('financial_statement')) {
                    $upload_data = $this->upload->data();
                    $financial_statementfile = 'uploads/'.$this->input->post('EntityName', TRUE).'/'.$upload_data['file_name'];
                } else {
                    $upload_errors[] = 'Financial statement: '.$this->upload->display_errors('', '');
                }
            }

            // Tax ID Document Upload
            if (!empty($_FILES['tax_id_doc']['name'])) {
                $config = $base_upload_config;
                $config['file_name'] = 'tax_id_doc_' . time();
                $this->upload->initialize($config);

                if ($this->upload->do_upload('tax_id_doc')) {
                    $upload_data = $this->upload->data();
                    $tax_id_docfile = 'uploads/'.$this->input->post('EntityName', TRUE).'/'.$upload_data['file_name'];
                } else {
                    $upload_errors[] = 'Tax clearance certificate: '.$this->upload->display_errors('', '');
                }
            }

            $additional_documents = $this->upload_additional_corporate_documents(
                $imagePath,
                $existing_additional_documents,
                true
            );
            $upload_errors = array_merge($upload_errors, $additional_documents['errors']);

            if (!empty($upload_errors)) {
                $this->toaster->error(implode(' ', $upload_errors));
                redirect(site_url('corporate_customers/update/'.$corporate_id));
                return;
            }

            $data = array(
                'EntityName' => $this->input->post('EntityName',TRUE),
                'DateOfIncorporation' => $this->input->post('DateOfIncorporation',TRUE),
                'RegistrationNumber' => $this->input->post('RegistrationNumber',TRUE),
                'entity_type' => $this->input->post('entity_type', True),
                'category' => $this->input->post('category', TRUE),
                'TaxIdentificationNumber' => $this->input->post('TaxIdentificationNumber',TRUE),
                'Country' => $this->input->post('Country',TRUE),
                'Branch' => $this->input->post('Branch',TRUE),
                'nature_of_business' => $this->input->post('nature_of_business',TRUE),
                'industry_sector' => $this->input->post('industry_sector',TRUE),
                'street' => $this->input->post('street',TRUE),
                'province' => $this->input->post('province',TRUE),
                'postal_code' => $this->input->post('postal_code',TRUE),
                'phone_number' => $full_phone_number,
                'city_town' => $this->input->post('city_town',TRUE),
                'contact_email' => $this->input->post('contact_email',TRUE),
                'website' => $this->input->post('website',TRUE),
                'key_management_info' => $this->input->post('key_management_info', TRUE),
                'business_info' => $this->input->post('business_info', TRUE),
                'financial_year_end' => $this->input->post('financial_year_end', TRUE),
                'casual_employees' => $this->input->post('casual_employees', TRUE) ?: 0,
                'permanent_employees' => $this->input->post('permanent_employees', TRUE) ?: 0,
                'company_certificate' => $company_certificatefile,
                'tax_id_doc' => $tax_id_docfile,
                'proof_physical_address' => $proof_physical_addressfile,
                'financial_statement' => $financial_statementfile,
                'director_nrc_copies' => $additional_documents['files']['director_nrc_copies'],
                'articles_of_association' => $additional_documents['files']['articles_of_association'],
                'business_profile' => $additional_documents['files']['business_profile'],
                'pacra_printout' => $additional_documents['files']['pacra_printout'],
                'LastUpdatedOn' => date('Y-m-d H:i:s'),
            );

            // Update corporate customer
            $this->Corporate_customers_model->update($corporate_id, $data);

            // Handle shareholders update
            $shareholder_upload_errors = $this->update_shareholders($corporate_id);
            if (!empty($shareholder_upload_errors)) {
                $this->toaster->error(implode(' ', $shareholder_upload_errors));
                redirect(site_url('corporate_customers/update/'.$corporate_id));
                return;
            }

            // Log the activity
            $logger = array(
                'user_id' => $this->session->userdata('user_id'),
                'activity' => 'Updated corporate customer '.$data['EntityName'],
                'activity_cate' => 'corporate_customer_registration',
            );
            log_activity($logger);

            $this->toaster->success('Success, Corporate customer and shareholders were updated');
            redirect(site_url('corporate_customers'));
        }
    }

    private function update_shareholders($corporate_id)
    {
        $upload_errors = array();
        // Get shareholder data from form
        $titles = $this->input->post('title');
        $first_names = $this->input->post('first_name');
        $last_names = $this->input->post('last_name');
        $genders = $this->input->post('gender');
        $nationalities = $this->input->post('nationality');
        $phone_numbers = $this->input->post('phone_number');
        $email_addresses = $this->input->post('email_address');
        $full_addresses = $this->input->post('full_address');
        $idtypes = $this->input->post('idtype');
        $idnumbers = $this->input->post('idnumber');
        $percentage_values = $this->input->post('percentage_value');
        $shareholder_ids = $this->input->post('shareholder_id');
        $idfiles = isset($_FILES['idfile']) ? $_FILES['idfile'] : array(
            'name' => array(), 'type' => array(), 'tmp_name' => array(),
            'error' => array(), 'size' => array()
        );

        if (!empty($titles)) {
            // First, remove all existing corporate_shareholders relationships
            $this->Corporate_shareholders_model->delete_by_corporate_id($corporate_id);

            $imagePath = APPPATH . '../uploads/'.$this->input->post('EntityName', TRUE).'/shareholders/';
            if (!is_dir($imagePath)) {
                if (!mkdir($imagePath, 0777, true) && !is_dir($imagePath)) {
                    return array('Unable to create the shareholder KYC upload directory.');
                }
            }

            for ($i = 0; $i < count($titles); $i++) {
                // Handle file upload for each shareholder
                $idfile = null;
                if (!empty($idfiles['name'][$i])) {
                    $php_upload_error = isset($idfiles['error'][$i]) ? (int) $idfiles['error'][$i] : UPLOAD_ERR_NO_FILE;
                    if ($php_upload_error !== UPLOAD_ERR_OK) {
                        $upload_errors[] = 'Shareholder #'.($i + 1).' ID file: '.$this->php_upload_error_message($php_upload_error);
                    } else {
                    $config['upload_path'] = $imagePath;
                    $config['allowed_types'] = 'pdf|doc|docx|jpg|jpeg|png';
                    $config['max_size'] = self::MAX_UPLOAD_SIZE_KB; // 100 MB per file
                    $config['file_name'] = 'shareholder_id_' . $i . '_' . time();
                    $config['remove_spaces'] = TRUE;

                    $this->upload->initialize($config);

                    // Manually set the file data for this specific file
                    $_FILES['temp_file']['name'] = $idfiles['name'][$i];
                    $_FILES['temp_file']['type'] = $idfiles['type'][$i];
                    $_FILES['temp_file']['tmp_name'] = $idfiles['tmp_name'][$i];
                    $_FILES['temp_file']['error'] = $idfiles['error'][$i];
                    $_FILES['temp_file']['size'] = $idfiles['size'][$i];

                    if ($this->upload->do_upload('temp_file')) {
                        $upload_data = $this->upload->data();
                        $idfile = 'uploads/'.$this->input->post('EntityName', TRUE).'/shareholders/'.$upload_data['file_name'];
                    } else {
                        $upload_errors[] = 'Shareholder #'.($i + 1).' ID file: '.$this->upload->display_errors('', '');
                    }
                    }
                }

                // Check if this is an existing shareholder or new one
                if (!empty($shareholder_ids[$i])) {
                    // Update existing shareholder
                    $shareholder_data = array(
                        'title'         => $titles[$i],
                        'first_name'    => $first_names[$i],
                        'last_name'     => $last_names[$i],
                        'gender'        => $genders[$i],
                        'nationality'   => $nationalities[$i],
                        'phone_number'  => $phone_numbers[$i],
                        'email_address' => $email_addresses[$i],
                        'full_address'  => $full_addresses[$i],
                        'idtype'        => $idtypes[$i],
                        'idnumber'      => isset($idnumbers[$i]) ? $idnumbers[$i] : '',
                    );

                    // Only update idfile if a new file was uploaded
                    if ($idfile) {
                        $shareholder_data['idfile'] = $idfile;
                    }

                    $this->Shareholders_model->update($shareholder_ids[$i], $shareholder_data);
                    $shareholder_id = $shareholder_ids[$i];
                } else {
                    // Create new shareholder
                    $shareholder_data = array(
                        'title'         => $titles[$i],
                        'first_name'    => $first_names[$i],
                        'last_name'     => $last_names[$i],
                        'gender'        => $genders[$i],
                        'nationality'   => $nationalities[$i],
                        'phone_number'  => $phone_numbers[$i],
                        'email_address' => $email_addresses[$i],
                        'full_address'  => $full_addresses[$i],
                        'added_by'      => $this->session->userdata('user_id'),
                        'idtype'        => $idtypes[$i],
                        'idnumber'      => isset($idnumbers[$i]) ? $idnumbers[$i] : '',
                        'idfile'        => $idfile,
                        'corporate_id'  => $corporate_id,
                        'approval_status' => 'Not Approved'
                    );

                    $shareholder_id = $this->Shareholders_model->insert($shareholder_data);
                }

                // Create corporate_shareholders relationship
                $corporate_shareholder = array(
                    'corporate_id' => $corporate_id,
                    'shareholder_id' => $shareholder_id,
                    'percentage_value' => $percentage_values[$i],
                );
                $this->Corporate_shareholders_model->insert($corporate_shareholder);
            }
        }

        return $upload_errors;
    }

    private function php_upload_error_message($error_code)
    {
        $messages = array(
            UPLOAD_ERR_INI_SIZE => 'The file exceeds the server upload-size limit.',
            UPLOAD_ERR_FORM_SIZE => 'The file exceeds the form upload-size limit.',
            UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was received.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server temporary folder is missing.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the file to disk.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload.',
        );

        return isset($messages[$error_code]) ? $messages[$error_code] : 'Upload failed with error code '.$error_code.'.';
    }

    public function delete($id)
    {
        $row = $this->Corporate_customers_model->get_by_id($id);

        if ($row) {
            $this->Corporate_customers_model->delete($id);
            $this->session->set_flashdata('message', 'Delete Record Success');
            redirect(site_url('corporate_customers'));
        } else {
            $this->session->set_flashdata('message', 'Record Not Found');
            redirect(site_url('corporate_customers'));
        }
    }
    public function approval_action($id)
    {
        if (!has_access('corporate_customers/approve')) show_error('You do not have permission to approve customers.', 403);
        $row = $this->Corporate_customers_model->get_by_id($id);
        if (!$row || $row->approval_status !== 'Not Approved') {
            $this->toaster->error('Only customers waiting for approval can be approved.');
            redirect('corporate_customers/read/' . (int)$id);
            return;
        }
        $notify = get_by_id('sms_settings','id','1');
        if ($row) {
            $this->Corporate_customers_model->update($id,array('approval_status'=>'Approved'));
            $this->Account_model->update_approval($id,array('account_status'=>'Active'));

            $logger = array(

                'user_id' => $this->session->userdata('user_id'),
                'activity' => 'corporate customer approved',
                'activity_cate' => 'customer_approval',

            );
            log_activity($logger);
            $this->toaster->success('Customer was approved successfully');
            redirect(site_url($this->input->post('return_to_customer') === '1' ? 'corporate_customers/read/' . (int)$id : 'corporate_customers/approve'));
        } else {

        }
    }
    public function reject_action($id)
    {
        $row = $this->Corporate_customers_model->get_by_id($id);

        if ($row) {
            $this->Corporate_customers_model->update($id,array('approval_status'=>'Rejected'));
            $this->toaster->success('Customer was approved successfully');
            redirect(site_url('corporate_customers/approve'));
        } else {

        }
    }
    public function _rules()
    {
        $this->form_validation->set_rules('EntityName', 'entityname', 'trim|required');
        $this->form_validation->set_rules('DateOfIncorporation', 'dateofincorporation', 'trim|required');
        $this->form_validation->set_rules('RegistrationNumber', 'registrationnumber', 'trim');
        $this->form_validation->set_rules('TaxIdentificationNumber', 'taxidentificationnumber', 'trim|required');
        $this->form_validation->set_rules('Country', 'country', 'trim|required');
        $this->form_validation->set_rules('Branch', 'branch', 'trim|required');
        $this->form_validation->set_rules('contact_email', 'contact email', 'trim|required|valid_email');
        $this->form_validation->set_rules('corporate_phone', 'phone number', 'trim|required');
        $this->form_validation->set_rules('id', 'id', 'trim');
        $this->form_validation->set_error_delimiters('<span class="text-danger">', '</span>');
    }

    /**
     * Search corporate customers for linking (AJAX)
     */
    public function search_corporate_ajax()
    {
        header('Content-Type: application/json');
        $term = $this->input->get('term', TRUE);
        if (empty($term)) {
            echo json_encode(array('results' => array()));
            return;
        }

        $results_raw = $this->Corporate_customers_model->search($term);
        $results = array();
        foreach ($results_raw as $c) {
            $results[] = array(
                'id' => $c->id,
                'client_id' => $c->ClientId,
                'name' => $c->EntityName,
                'reg_number' => $c->RegistrationNumber,
                'email' => $c->contact_email,
                'phone' => $c->phone_number,
                'already_linked' => !empty($c->linked_individual_id)
            );
        }

        echo json_encode(array('results' => $results));
    }

    /**
     * Link an individual customer to a corporate customer (AJAX)
     */
    public function link_individual()
    {
        header('Content-Type: application/json');
        $corporate_id = $this->input->post('corporate_id', TRUE);
        $individual_id = $this->input->post('individual_id', TRUE);

        if (empty($corporate_id) || empty($individual_id)) {
            echo json_encode(array('status' => 'error', 'message' => 'Missing required fields'));
            return;
        }

        $corporate = $this->Corporate_customers_model->get_by_id($corporate_id);
        if (!$corporate) {
            echo json_encode(array('status' => 'error', 'message' => 'Corporate customer not found'));
            return;
        }

        $individual = get_by_id('individual_customers', 'id', $individual_id);
        if (!$individual) {
            echo json_encode(array('status' => 'error', 'message' => 'Individual customer not found'));
            return;
        }

        if (!empty($corporate->linked_individual_id) && $corporate->linked_individual_id != $individual_id) {
            echo json_encode(array('status' => 'error', 'message' => 'This business is already linked to another individual'));
            return;
        }

        $this->Corporate_customers_model->update($corporate_id, array('linked_individual_id' => $individual_id));

        echo json_encode(array(
            'status' => 'success',
            'message' => 'Business linked successfully',
            'corporate' => array(
                'id' => $corporate->id,
                'name' => $corporate->EntityName
            )
        ));
    }

    /**
     * Unlink an individual customer from a corporate customer (AJAX)
     */
    public function unlink_individual()
    {
        header('Content-Type: application/json');
        $corporate_id = $this->input->post('corporate_id', TRUE);

        if (empty($corporate_id)) {
            echo json_encode(array('status' => 'error', 'message' => 'Missing corporate ID'));
            return;
        }

        $this->Corporate_customers_model->update($corporate_id, array('linked_individual_id' => NULL));
        echo json_encode(array('status' => 'success', 'message' => 'Business unlinked successfully'));
    }

    /**
     * Get corporate customers linked to an individual (AJAX)
     */
    public function get_linked_corporates($individual_id)
    {
        header('Content-Type: application/json');
        $corporates = $this->Corporate_customers_model->get_by_linked_individual($individual_id);

        $results = array();
        foreach ($corporates as $c) {
            $results[] = array(
                'id' => $c->id,
                'client_id' => $c->ClientId,
                'name' => $c->EntityName,
                'reg_number' => $c->RegistrationNumber,
                'email' => $c->contact_email,
                'phone' => $c->phone_number
            );
        }

        echo json_encode(array('status' => 'success', 'linked' => !empty($results), 'corporates' => $results));
    }

}
