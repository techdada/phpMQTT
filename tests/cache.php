<?php
require __DIR__.'/../phpMQTT.php';

function cacheCheck($ok, $message) { if (!$ok) throw new RuntimeException($message); }
// Use a temporary file as a write-only transport: no network or broker.
$mqtt = new techdada\phpMQTT('unused.invalid',1883,'cache',null,false);
$socket = new ReflectionProperty($mqtt, 'socket'); $socket->setAccessible(true);
$history = new ReflectionProperty($mqtt, 'topichistory'); $history->setAccessible(true);
$stream = tmpfile(); $socket->setValue($mqtt, $stream);
$mqtt->historyLimit = 3;
for ($i=0; $i<10; $i++) cacheCheck($mqtt->publish('test/'.$i, str_repeat('secret payload',1000),0,true), 'Local send failed');
$cached = $history->getValue($mqtt);
cacheCheck(count($cached) === 3 && array_keys($cached) === array('test/7','test/8','test/9'), 'Unbounded topic history');
foreach ($cached as $hash) cacheCheck(strlen($hash) === 64 && ctype_xdigit($hash), 'Payload retained in history');
$before = ftell($stream);
cacheCheck($mqtt->publishwhenchanged('test/9',str_repeat('secret payload',1000),0,true), 'Unchanged send failed');
cacheCheck(ftell($stream) === $before, 'Unchanged payload not suppressed');
cacheCheck($mqtt->publishwhenchanged('test/9',str_repeat('secret payload',1000),0,false), 'Changed retain flag failed');
cacheCheck(ftell($stream) > $before, 'Changed retain flag suppressed');
$mqtt->historyLimit = 0;
$mqtt->publish('test/clear','data');
cacheCheck($history->getValue($mqtt) === array(), 'Disabled cache retained entries');
$mqtt->historyLimit = 3;
$mqtt->publish('test/final','data');
$mqtt->close();
cacheCheck($history->getValue($mqtt) === array(), 'Closed connection kept old history');
$stream = tmpfile(); $socket->setValue($mqtt, $stream);
cacheCheck($mqtt->publishwhenchanged('test/final','data'), 'Send after reconnect failed');
cacheCheck(ftell($stream) > 0, 'Old history suppressed publish on new connection');
$mqtt->close();
echo "PASS bounded fingerprint cache, change detection and connection cleanup\n";