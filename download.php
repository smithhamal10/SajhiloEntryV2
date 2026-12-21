<?php
require __DIR__.'/app/bootstrap.php';$u=require_active();$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
$q=db()->prepare('SELECT original_name,xml_name FROM conversions WHERE id=? AND user_id=?');$q->execute([$id,$u['id']]);$r=$q->fetch();if(!$r){http_response_code(404);exit('Conversion not found.');}
$name=basename($r['xml_name']);$path=__DIR__.'/uploads/xml/'.$name;if(!is_file($path)) {http_response_code(404);exit('XML file not found.');}
$xml=file_get_contents($path);$dom=new DOMDocument();$old=libxml_use_internal_errors(true);$ok=$dom->loadXML($xml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($old);if(!$ok||$dom->documentElement->tagName!=='ASYCUDA'){http_response_code(500);exit('Stored XML is invalid.');}
$download=pathinfo($r['original_name'],PATHINFO_FILENAME).'.xml';while(ob_get_level())ob_end_clean();header('Content-Type: application/xml; charset=UTF-8');header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="'.rawurlencode($download).'"');echo $xml;exit;
