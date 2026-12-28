<?php
// Exercise the IMAP fetch, HTML body, attachment metadata and attachment download together.
set_include_path('/opt/z-push' . PATH_SEPARATOR . get_include_path());
require 'lib/core/zpushdefs.php';
require 'lib/utils/utils.php';
require 'lib/utils/stringstreamwrapper.php';
require 'include/mimeDecode.php';
require 'backend/imap/mimePart.php';
require 'lib/core/streamer.php';
require 'lib/syncobjects/syncobject.php';
require 'lib/syncobjects/syncbaseattachment.php';
require 'lib/wbxml/wbxmldefs.php';
require 'lib/wbxml/wbxmlencoder.php';
require 'lib/wbxml/replacenullcharfilter.php';

class ZLog {
    static function IsWbxmlDebugEnabled() { return false; }
    static function Write($level, $message) {}
}
class BackendDiff {}
interface ISearchProvider {}
class SyncMail {}
class SyncBaseBody {}
class SyncMailFlags {}
class SyncItemOperationsAttachment {}
class Mail_RFC822 { function parseAddressList(...$args) { return []; } }
class Request {
    static public $user = 'fixture';
    static public $device = 'androidtest';
    static function GetUser() { return self::$user; }
    static function GetDeviceID() { return self::$device; }
    static function GetDeviceType() { return 'Android'; }
    static function GetProtocolVersion() { return '14.1'; }
}

require 'backend/imap/imap.php';
class ImageBackend extends BackendIMAP {
    function __construct($imap) { (new ReflectionProperty(BackendIMAP::class, 'mbox'))->setValue($this, $imap); }
    function getImapIdFromFolderId($id) { return 'INBOX'; }
    function getUidFromId($folderid, $id) { return $id; }
    function StatMessage($folderid, $id) { return ['flags' => 1]; }
    function imap_reopen_folder($id, $force = false) { return true; }
}
class ImageOptions {
    function __construct(private $limit = SYNC_TRUNCATION_2K) {}
    function GetTruncation() { return $this->limit; }
    function GetMimeSupport() { return 0; }
    function GetBodyPreference() { return [SYNC_BODYPREFERENCE_HTML]; }
    function BodyPreference($type) { return $this; }
    function GetPreview() { return 0; }
}

function checkImage($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
    echo "OK: $label\n";
}
$box = '{fixture-imap:143/imap/notls}INBOX';
$imap = imap_open($box, 'fixture', 'fixture-test-only');
$backend = new ImageBackend($imap);
$options = new ImageOptions();
$jpeg = "\xff\xd8" . str_repeat('a', 1024) . "\xff\xd9";
$png = "\x89PNG\r\n\x1a\n" . str_repeat('b', 768);
$html = '<img data-src="data:image/jpeg;base64,YQ==" src="https://example.invalid/logo">'
      . '<img src="data:image/jpeg;base64, ' . base64_encode($jpeg) . '">'
      . str_repeat(' ', 400) . "<IMG SRC='data:image/png;base64," . base64_encode($png) . "'>"
      . '<img src="data:image/png;base64,' . base64_encode($jpeg) . '">'
      . '<img src="data:image/jpeg;base64,YQ=="><img src="data:image/png;base64,%%%">';
$raw = "From: fixture@example.test\r\nSubject: inline-test\r\nDate: Mon, 1 Jun 2026 12:00:00 +0000\r\n"
     . "Content-Type: multipart/mixed; boundary=outer\r\n\r\n"
     . "--outer\r\nContent-Type: multipart/related; boundary=inner\r\n\r\n"
     . "--inner\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
     . quoted_printable_encode($html) . "\r\n--inner\r\nContent-Type: image/jpeg\r\n"
     . "Content-Disposition: attachment; filename=photo.jpg\r\nContent-Transfer-Encoding: base64\r\n\r\n"
     . chunk_split(base64_encode($jpeg)) . "--inner--\r\n--outer\r\nContent-Type: image/png\r\n"
     . "Content-ID: <keep@example.test>\r\nContent-Disposition: attachment; filename=logo.png\r\n"
     . "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($png)) . "--outer--\r\n";
checkImage(imap_append($imap, $box, $raw), 'append nested fixture');
$ids = imap_search($imap, 'SUBJECT "inline-test"', SE_UID);
checkImage(count($ids ?: []) === 1, 'fixture UID');
$id = $ids[0];
$mail = $backend->GetMessage('inbox', $id, $options);
$stream = fopen('php://memory', 'w+');
$encoder = new WBXMLEncoder($stream);
$encoder->startTag(SYNC_AIRSYNCBASE_DATA);
$encoder->contentStream($mail->asbody->data);
$encoder->endTag();
rewind($stream);
$body = stream_get_contents($stream);
checkImage(!$mail->asbody->truncated && str_contains($body, 'cid:keep@example.test') && strlen($body) < 2048, 'rewrite before truncation');
checkImage(str_contains($body, 'https://example.invalid/logo') && str_contains($body, 'data-src="data:image/jpeg;base64,YQ=="'), 'other sources preserved');
checkImage(str_contains($body, 'data:image/jpeg;base64,YQ==') && str_contains($body, 'data:image/png;base64,%%%'), 'unmatched and malformed sources preserved');
checkImage(str_contains($body, 'data:image/png;base64,' . base64_encode($jpeg)), 'different media types never match');
checkImage(count($mail->asattachments) === 2, 'reuse both attachments');
foreach ($mail->asattachments as $attachment) {
    $cid = $attachment->contentid;
    checkImage($attachment->isinline === 1 && $cid && str_contains($body, 'cid:' . $cid), 'inline reference matches metadata');
    $expected = $attachment->displayname === 'logo.png' ? $png : $jpeg;
    if ($expected === $png) checkImage($cid === 'keep@example.test', 'preserve existing content ID');
    $encoder->startTag(SYNC_AIRSYNCBASE_ATTACHMENT);
    $attachment->Encode($encoder);
    $encoder->endTag();
    rewind($stream);
    checkImage(substr_count(stream_get_contents($stream), $cid) === 2, 'one body reference and one encoded content ID');
    $fetch = $backend->GetAttachmentData($attachment->filereference);
    checkImage(stream_get_contents($fetch->data) === $expected, 'original attachment bytes via file reference');
}
$short = $backend->GetMessage('inbox', $id, new ImageOptions(SYNC_TRUNCATION_512B));
checkImage($short->asbody->truncated && !$short->asattachments[0]->isinline && $short->asattachments[1]->isinline,
    'image outside truncated HTML remains a regular attachment');
foreach ([['fixture', 'other'], ['other', 'androidtest']] as [$user, $device]) {
    Request::$user = $user;
    Request::$device = $device;
    $normal = $backend->GetMessage('inbox', $id, $options);
    checkImage($normal->asbody->truncated && !str_contains(stream_get_contents($normal->asbody->data), 'cid:')
        && !$normal->asattachments[0]->isinline && !$normal->asattachments[1]->isinline, 'opt-in requires both user and device');
}
imap_close($imap);
