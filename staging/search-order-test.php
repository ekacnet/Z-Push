<?php
error_reporting(E_ALL & ~E_DEPRECATED);
define('LOGLEVEL_DEBUG', 1); define('LOGLEVEL_WARN', 2);
define('SEARCH_MAXRESULTS', 3); define('SYNC_FILTERTIME_MAX', 0);
foreach (['1DAY','3DAYS','1WEEK','2WEEKS','1MONTH','3MONTHS','6MONTHS'] as $n=>$v) define('SYNC_FILTERTYPE_'.$v, $n+1);
class ZLog { public static function Write($level, $text) {} }
class BackendDiff {} interface ISearchProvider {}
set_include_path('/opt/z-push' . PATH_SEPARATOR . get_include_path());
require '/opt/z-push/backend/imap/imap.php';
class SearchTestBackend extends BackendIMAP {
    public function __construct($mbox, $server) {
        foreach (['mbox'=>$mbox, 'server'=>$server] as $k=>$v) (new ReflectionProperty(BackendIMAP::class,$k))->setValue($this,$v);
    }
    protected function getImapIdFromFolderId($id) { return $id; }
    protected function getFolderIdFromImapId($id,$case_sensitive=true) { return in_array($id,['INBOX','Archive']) ? $id : false; }
}
class SearchTestCpo {
    function __construct(private $range, private $recursive, private $find=false) {}
    function GetFindSearchId(){return $this->find ? 'test' : null;}
    function GetSearchRange(){return $this->range;} function GetFindRange(){return $this->range;}
    function GetSearchFolderid(){return 'INBOX';} function GetFindFolderId(){return 'INBOX';}
    function GetSearchDeepTraversal(){return $this->recursive;} function GetFindDeepTraversal(){return $this->recursive;}
    function GetSearchFreeText(){return 'orderfixture';} function GetFindFreeText(){return 'orderfixture';}
    function GetSearchValueGreater(){return null;} function GetSearchValueLess(){return null;}
}
function check($actual,$expected,$label) { if ($actual !== $expected) throw new RuntimeException($label.' got '.json_encode($actual)); echo "OK: $label\n"; }
$box='{fixture-imap:143/imap/notls}'; $imap=imap_open($box.'INBOX','fixture','fixture-test-only');
if (!$imap) throw new RuntimeException('Fixture login failed');
check(imap_createmailbox($imap,$box.'Archive'),true,'create archive');
foreach ([['INBOX','01-Dec-2025 12:00:00 +0000'],['INBOX','01-Dec-2026 12:00:00 +0000'],['INBOX','01-Jan-2025 12:00:00 +0000'],['Archive','02-Dec-2026 12:00:00 +0000'],['Archive','01-Jun-2026 12:00:00 +0000']] as [$folder,$date]) {
    $raw="From: fixture@example.test\r\nTo: fixture@example.test\r\nSubject: orderfixture\r\nDate: Thu, 1 Jan 1970 00:00:00 +0000\r\n\r\nhello\r\n";
    check(imap_append($imap,$box.$folder,$raw,null,$date),true,'append '.$folder.' '.$date);
}
$b=new SearchTestBackend($imap,$box);
function rows($r){unset($r['range'],$r['searchtotal']);return array_map(fn($v)=>$v['longid'],$r);}
$r=$b->GetMailboxSearchResults(new SearchTestCpo('0-1',false)); check(rows($r),['INBOX:2','INBOX:1'],'single folder arrival order'); check($r['searchtotal'],3,'single folder total');
$r=$b->GetMailboxSearchResults(new SearchTestCpo('1-2',false)); check(rows($r),['INBOX:1','INBOX:3'],'single folder nonzero page');
$r=$b->GetMailboxSearchResults(new SearchTestCpo('0-2',true)); check(rows($r),['Archive:1','INBOX:2','Archive:2'],'global newest first'); check($r['searchtotal'],5,'recursive total');
$r=$b->GetMailboxSearchResults(new SearchTestCpo('3-4',true)); check(rows($r),['INBOX:1','INBOX:3'],'recursive second page'); check($r['range'],'3-4','second page range');
$r=$b->GetMailboxSearchResults(new SearchTestCpo('0-2',true,true)); check(rows($r),['Archive:1','INBOX:2','Archive:2'],'FIND shares ordering');
imap_close($imap);
