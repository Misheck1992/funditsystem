<?php
// The footer prints flash messages inside JS strings; messages can carry user-entered values.
function check_sales($c,$m){ if(!$c){fwrite(STDERR,"FAIL: $m\n"); debug_print_backtrace(); exit(1);} echo "ok - $m\n"; }
$src=file_get_contents(dirname(__DIR__).'/application/views/admin/footer.php');
check_sales(preg_match('/(<\?php if \(\$this->session->flashdata\(\'success\'\)\).*?<\?php ?\}\s*\?>)/s',$src,$mm)===1,'Footer toastr block found');
$fragment=$mm[1];
$render=function($kind,$message) use($fragment) {
    $session=new class($kind,$message) {
        private $k,$m; public function __construct($k,$m){$this->k=$k;$this->m=$m;}
        public function flashdata($k){return $k===$this->k?$this->m:null;}
    };
    $ctx=new class($session){public $session; public function __construct($s){$this->session=$s;}
        public function run($fragment){ob_start(); eval('?>'.$fragment); return ob_get_clean();}};
    return $ctx->run($fragment);
};
$evil='Customer "Bob" </script><script>alert(1)</script> it\'s & <b>';
foreach(array('success','error','warning','info') as $kind) {
    $out=$render($kind,$evil);
    check_sales(preg_match('/toastr\["'.$kind.'"\]\((.*)\);/',$out,$m)===1,"$kind toast rendered");
    $arg=$m[1];
    check_sales(stripos($out,'</script>')===false&&strpos($out,'<script')===false&&strpos($out,'<b>')===false,"$kind message cannot close the script tag");
    check_sales(json_decode($arg)===$evil,"$kind message is a valid JS string literal decoding to the original text");
    check_sales(strpos($arg,'"Bob"')===false&&strpos($arg,"'")===false,"$kind quotes are escaped");
}
check_sales(trim($render('error',null))==='','No flash prints nothing');
echo "CRM footer flash passed.\n";
