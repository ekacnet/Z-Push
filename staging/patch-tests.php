<?php
error_reporting(E_ALL & ~E_DEPRECATED);
function verify($actual, $expected, $label) {
    if ($actual !== $expected) {
        throw new RuntimeException($label . ' mismatch: ' . var_export($actual, true));
    }
    echo "OK: $label\n";
}
define('LOGLEVEL_DEBUG', 1);
class ZLog { public static function Write($level, $text) {} }
require '/opt/z-push/lib/utils/utils.php';
require '/opt/z-push/include/mimeDecode.php';
verify(Utils::FilterPlusAddressingFromEmail('fixture+tag@example.test'), 'fixture@example.test', 'plus alias');
verify(Utils::FilterPlusAddressingFromEmail('fixture@example.test'), 'fixture@example.test', 'plain address');
$message = (object) ['ctype_primary' => 'multipart', 'ctype_secondary' => 'alternative', 'parts' => [
    (object) ['ctype_primary' => 'text', 'ctype_secondary' => 'plain', 'disposition' => 'inline', 'body' => 'fixture'],
    (object) ['ctype_primary' => 'text', 'ctype_secondary' => 'html', 'disposition' => 'inline', 'body' => '<p>fixture</p>'],
]];
$body = '';
verify(Mail_mimeDecode::getBodyRecursive($message, 'plain', $body), true, 'inline alternative selected');
verify($body, 'fixture', 'plain body retained');
verify($message->parts[1]->hide, true, 'other alternative omitted from attachments');
$body = '';
verify(Mail_mimeDecode::getBodyRecursive($message, 'html', $body), true, 'HTML alternative selected');
verify($body, '<p>fixture</p>', 'HTML body retained');
set_include_path('/opt/z-push' . PATH_SEPARATOR . get_include_path());
class BackendDiff {}
interface ISearchProvider {}
require '/opt/z-push/backend/imap/imap.php';
$extract = new ReflectionMethod(BackendIMAP::class, 'extractSearchFolder');
$folder = null;
verify($extract->invokeArgs(null, ['folder:Archive needle', &$folder]), 'needle', 'folder qualifier removed from query');
verify($folder, 'Archive', 'folder qualifier extracted');
verify($extract->invokeArgs(null, ['needle', &$folder]), 'needle', 'plain search unchanged');
verify($folder, null, 'plain search has no folder qualifier');
$imap = imap_open('{fixture-imap:143/imap/notls}INBOX', 'fixture', 'fixture-test-only');
if (!$imap) throw new RuntimeException('IMAP login: ' . imap_last_error());
$box = '{fixture-imap:143/imap/notls}';
$raw = "From: fixture@example.test\r\nTo: fixture@example.test\r\nSubject: Fixture move\r\n\r\nMove me.\r\n";
verify(imap_createmailbox($imap, $box . 'Archive'), true, 'create folder');
verify(imap_append($imap, $box . 'INBOX', $raw), true, 'append message');
$ids = imap_search($imap, 'SUBJECT "Fixture move"', SE_UID);
verify(count($ids ?: []), 1, 'search returns one UID');
verify(imap_mail_move($imap, (string) $ids[0], 'Archive', CP_UID), true, 'move by UID');
verify(imap_expunge($imap), true, 'expunge source');
verify(imap_reopen($imap, $box . 'Archive'), true, 'reopen target');
verify(count(imap_search($imap, 'SUBJECT "Fixture move"', SE_UID) ?: []), 1, 'target contains moved message');
imap_close($imap);
