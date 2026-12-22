<?php
/**
 * 从 APK 里的二进制 AndroidManifest.xml 读出 versionCode / versionName / 包名。
 * 服务器上没有 aapt，只能自己解 AXML。
 */
function apk_manifest_info($apkPath) {
    $out = array('package' => '', 'versionCode' => '', 'versionName' => '');
    if (!class_exists('ZipArchive')) return $out;
    $z = new ZipArchive();
    if ($z->open($apkPath) !== true) return $out;
    $bin = $z->getFromName('AndroidManifest.xml');
    $z->close();
    if ($bin === false || strlen($bin) < 8) return $out;

    $len = strlen($bin);
    $off = 8;                 // 跳过文件头
    $strings = array();

    while ($off + 8 <= $len) {
        $type  = unpack('v', substr($bin, $off, 2))[1];
        $hsize = unpack('v', substr($bin, $off + 2, 2))[1];
        $size  = unpack('V', substr($bin, $off + 4, 4))[1];
        if ($size <= 0 || $off + $size > $len) break;

        if ($type === 0x0001) {                       // 字符串池
            $count    = unpack('V', substr($bin, $off + 8, 4))[1];
            $flags    = unpack('V', substr($bin, $off + 16, 4))[1];
            $strStart = unpack('V', substr($bin, $off + 20, 4))[1];
            $utf8 = ($flags & 0x100) !== 0;
            for ($i = 0; $i < $count; $i++) {
                $so = unpack('V', substr($bin, $off + 28 + $i * 4, 4))[1];
                $p = $off + $strStart + $so;
                if ($p >= $len) { $strings[] = ''; continue; }
                if ($utf8) {
                    $n = ord($bin[$p]); $p++;
                    if ($n & 0x80) { $n = (($n & 0x7f) << 8) | ord($bin[$p]); $p++; }
                    $n2 = ord($bin[$p]); $p++;
                    if ($n2 & 0x80) { $n2 = (($n2 & 0x7f) << 8) | ord($bin[$p]); $p++; }
                    $strings[] = substr($bin, $p, $n2);
                } else {
                    $n = unpack('v', substr($bin, $p, 2))[1]; $p += 2;
                    $s = substr($bin, $p, $n * 2);
                    $strings[] = function_exists('mb_convert_encoding')
                        ? mb_convert_encoding($s, 'UTF-8', 'UTF-16LE')
                        : iconv('UTF-16LE', 'UTF-8//IGNORE', $s);
                }
            }
        } elseif ($type === 0x0102) {                 // 开始标签
            $nameIdx  = unpack('V', substr($bin, $off + 20, 4))[1];
            $attrSt   = unpack('v', substr($bin, $off + 24, 2))[1];
            $attrSize = unpack('v', substr($bin, $off + 26, 2))[1];
            $attrCnt  = unpack('v', substr($bin, $off + 28, 2))[1];
            $tag = isset($strings[$nameIdx]) ? $strings[$nameIdx] : '';
            if ($tag === 'manifest' && $attrCnt > 0) {
                $base = $off + 16 + $attrSt;
                for ($i = 0; $i < $attrCnt; $i++) {
                    $a = $base + $i * $attrSize;
                    if ($a + $attrSize > $len) break;
                    $nmIdx = unpack('V', substr($bin, $a + 4, 4))[1];
                    $raw   = unpack('V', substr($bin, $a + 8, 4))[1];
                    $dtype = ord($bin[$a + 15]);
                    $data  = unpack('V', substr($bin, $a + 16, 4))[1];
                    $an = isset($strings[$nmIdx]) ? $strings[$nmIdx] : '';
                    if ($an === 'versionCode') {
                        $out['versionCode'] = (string)$data;
                    } elseif ($an === 'versionName') {
                        if ($raw !== 0xFFFFFFFF && isset($strings[$raw])) $out['versionName'] = $strings[$raw];
                        elseif ($dtype === 0x03 && isset($strings[$data]))   $out['versionName'] = $strings[$data];
                    } elseif ($an === 'package') {
                        if ($raw !== 0xFFFFFFFF && isset($strings[$raw])) $out['package'] = $strings[$raw];
                        elseif ($dtype === 0x03 && isset($strings[$data]))   $out['package'] = $strings[$data];
                    }
                }
                break;
            }
        }
        $off += $size;
    }
    return $out;
}
