<?php

declare(strict_types=1);

namespace OziCrawler\Dedupe;

class Simhash
{
    /**
     * Compute 64-bit simhash
     * 
     * @param string[] $tokens
     * @return string 16 hex chars
     */
    public function compute(array $tokens): string
    {
        if (empty($tokens)) {
            return str_repeat('0', 16);
        }

        $v = array_fill(0, 64, 0);
        $weights = array_count_values($tokens);

        foreach ($weights as $token => $count) {
            $weight = log($count + 1);
            $hashBin = $this->hash64bin($token);
            
            for ($i = 0; $i < 64; $i++) {
                // Check if i-th bit is 1
                $byteIdx = (int)($i / 8);
                $bitIdx = $i % 8;
                if ((ord($hashBin[$byteIdx]) >> $bitIdx) & 1) {
                    $v[$i] += $weight;
                } else {
                    $v[$i] -= $weight;
                }
            }
        }

        $resBytes = array_fill(0, 8, 0);
        for ($i = 0; $i < 64; $i++) {
            if ($v[$i] > 0) {
                $byteIdx = (int)($i / 8);
                $bitIdx = $i % 8;
                $resBytes[$byteIdx] |= (1 << $bitIdx);
            }
        }

        $hex = '';
        foreach ($resBytes as $byte) {
            $hex .= str_pad(dechex($byte), 2, '0', STR_PAD_LEFT);
        }

        return $hex;
    }

    /**
     * 64-bit binary hash of a string (8 bytes)
     */
    private function hash64bin(string $string): string
    {
        return substr(sha1($string, true), 0, 8);
    }

    /**
     * Calculate Hamming distance between two hex simhashes
     */
    public function hammingDistance(string $hex1, string $hex2): int
    {
        if (!ctype_xdigit($hex1) || !ctype_xdigit($hex2) || strlen($hex1) !== strlen($hex2)) {
            return 64;
        }
        $bin1 = hex2bin($hex1);
        $bin2 = hex2bin($hex2);

        if ($bin1 === false || $bin2 === false) {
            return 64;
        }

        $xor = $bin1 ^ $bin2;
        $distance = 0;
        
        for ($i = 0; $i < strlen($xor); $i++) {
            $distance += $this->popcount(ord($xor[$i]));
        }
        
        return $distance;
    }

    /**
     * Count set bits in an integer (8-bit)
     */
    private function popcount(int $n): int
    {
        $count = 0;
        while ($n > 0) {
            $n &= ($n - 1);
            $count++;
        }
        return $count;
    }
}
