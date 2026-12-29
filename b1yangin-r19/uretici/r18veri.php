<?php
define('ABSPATH','/');
function add_action(...$a){} function add_filter(...$a){} function get_option(...$a){return false;}
require '/tmp/n/tema/b1-inc/r18.php';
$g=[]; foreach(array(17,56,19,37,20,51,18,46,121,123,125,127,129,131,7,61) as $t) $g[$t]=b1r18_slide_override($t);
file_put_contents('/tmp/n/uret/r18.json', json_encode(['veri'=>b1r18_data(),'harita'=>b1r18_term_map(),'slayt'=>$g,'foto'=>b1r18_term_photos(),'medya'=>b1r18_media()], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
