<?php
/*
	qrcode.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.

	Redistribution and use in source and binary forms, with or without
	modification, are permitted provided that the following conditions are met:

	1. Redistributions of source code must retain the above copyright notice, this
	   list of conditions and the following disclaimer.

	2. Redistributions in binary form must reproduce the above copyright notice,
	   this list of conditions and the following disclaimer in the documentation
	   and/or other materials provided with the distribution.

	THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND
	ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
	WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
	DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT OWNER OR CONTRIBUTORS BE LIABLE FOR
	ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
	(INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
	LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND
	ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT
	(INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
	SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.

	The views and conclusions contained in the software and documentation are those
	of the authors and should not be interpreted as representing official policies
	of XigmaNAS®, either expressed or implied.
 */

namespace common;

/**
 *	Minimal QR code generator, written for the otpauth:// links of the TOTP setup.
 *
 *	Only byte mode and the error correction levels M (default) and Q are supported, in
 *	versions 1 to 10 (up to 213 bytes with M, 151 bytes with Q). That is enough for an
 *	otpauth:// link and keeps the code small. Level Q is for codes with a logo in the middle.
 *	The result is returned as a matrix, and as an SVG image that needs no JavaScript.
 *
 *	The algorithm follows ISO/IEC 18004.
 */
class qrcode {
	private const MAX_VERSION = 10;
	public const LEVEL_M = 'M';
	public const LEVEL_Q = 'Q';
//	error correction codewords per block, index = version
	private const ECC_PER_BLOCK = ['M' => [0,10,16,26,18,24,16,18,22,22,26],'Q' => [0,13,22,18,26,18,24,18,22,20,24]];
//	number of error correction blocks, index = version
	private const NUM_BLOCKS = ['M' => [0,1,1,1,2,2,4,4,4,5,5],'Q' => [0,1,1,2,2,4,4,6,6,8,8]];
//	format bits of the levels
	private const FORMAT_BITS = ['M' => 0,'Q' => 3];
	private const N1 = 3;
	private const N2 = 3;
	private const N3 = 40;
	private const N4 = 10;
	private static ?array $exp = null;
	private static ?array $log = null;
	private int $version;
	private string $level;
	private int $size;
	private array $modules = [];
	private array $is_function = [];
/**
 *	Encode text as a QR code.
 *	@param string $text
 *	@param string $level LEVEL_M or LEVEL_Q.
 *	@return array|null Rows of booleans (true = dark module), or null if the text is too long.
 */
	public static function encode(string $text,string $level = self::LEVEL_M): ?array {
		if(!isset(self::FORMAT_BITS[$level])):
			return null;
		endif;
		$bytes = array_values(unpack('C*',$text) ?: []);
		for($version = 1;$version <= self::MAX_VERSION;$version++):
			$capacity = self::data_codewords($version,$level);
			$count_bits = ($version <= 9) ? 8 : 16;
			$needed_bits = 4 + $count_bits + 8 * count($bytes);
			if($needed_bits <= $capacity * 8):
				$qr = new self($version,$level);
				return $qr->build($bytes,$capacity,$count_bits);
			endif;
		endfor;
		return null;
	}
/**
 *	Make an SVG image of a matrix.
 *	@param array $matrix From encode().
 *	@param int $module_size Pixels per module.
 *	@param int $border Quiet zone in modules (the standard asks for 4).
 *	@param string|null $logo Data URI of an image to put in the middle. Only use it with a
 *	code made with error correction level Q, the image hides about 5 % of the modules.
 *	@param bool $rounded Draw soft dots and rounded corner squares instead of plain squares.
 *	@return string
 */
	public static function to_svg(array $matrix,int $module_size = 5,int $border = 4,?string $logo = null,bool $rounded = false): string {
		$size = count($matrix);
		$dimension = ($size + 2 * $border);
		$path = '';
		$finders = '';
		if($rounded):
//			the three corner squares are drawn as shapes, the other modules as small rounded squares
			$corners = [[0,0],[$size - 7,0],[0,$size - 7]];
			foreach($corners as [$cx,$cy]):
				$x0 = $cx + $border;
				$y0 = $cy + $border;
				$finders .= sprintf(
					'<rect x="%1$d" y="%2$d" width="7" height="7" rx="2" fill="#000000"/>'
					. '<rect x="%3$d" y="%4$d" width="5" height="5" rx="1.4" fill="#ffffff"/>'
					. '<rect x="%5$d" y="%6$d" width="3" height="3" rx="0.9" fill="#000000"/>',
					$x0,$y0,$x0 + 1,$y0 + 1,$x0 + 2,$y0 + 2
				);
			endforeach;
			for($y = 0;$y < $size;$y++):
				for($x = 0;$x < $size;$x++):
					if(!$matrix[$y][$x]):
						continue;
					endif;
					$in_corner = ($y < 7 && ($x < 7 || $x >= $size - 7)) || ($y >= $size - 7 && $x < 7);
					if($in_corner):
						continue;
					endif;
					$path .= sprintf('<use href="#d" x="%d" y="%d"/>',$x + $border,$y + $border);
				endfor;
			endfor;
		else:
			for($y = 0;$y < $size;$y++):
				for($x = 0;$x < $size;$x++):
					if($matrix[$y][$x]):
						$path .= sprintf('M%d,%dh1v1h-1z',$x + $border,$y + $border);
					endif;
				endfor;
			endfor;
		endif;
		$logo_svg = '';
		if($logo !== null && preg_match('~^data:image/png;base64,[A-Za-z0-9+/=]+$~',$logo) === 1):
//			odd number of modules, so that the image is centered on the modules
			$logo_size = (int)round($size * 0.22);
			if($logo_size % 2 === 0):
				$logo_size++;
			endif;
			$logo_pos = $border + intdiv($size - $logo_size,2);
			$logo_svg = sprintf(
				'<rect x="%1$d" y="%1$d" width="%2$d" height="%2$d" fill="#ffffff"/><image x="%3$d" y="%3$d" width="%4$d" height="%4$d" href="%5$s"/>',
				$logo_pos - 1,
				$logo_size + 2,
				$logo_pos,
				$logo_size,
				$logo
			);
		endif;
		if($rounded):
//			one rounded square (0.9 module wide), repeated for every dark module
			$path = '<defs><rect id="d" x="0.05" y="0.05" width="0.9" height="0.9" rx="0.3" fill="#000000"/></defs>' . $path;
		else:
			$path = '<path d="' . $path . '" fill="#000000"/>';
		endif;
		return sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" width="%2$d" height="%2$d" shape-rendering="%5$s">'
			. '<rect width="100%%" height="100%%" fill="#ffffff"/>%3$s%6$s%4$s</svg>',
			$dimension,
			$dimension * $module_size,
			$path,
			$logo_svg,
			$rounded ? 'geometricPrecision' : 'crispEdges',
			$finders
		);
	}
	private function __construct(int $version,string $level) {
		$this->version = $version;
		$this->level = $level;
		$this->size = $version * 4 + 17;
		$this->modules = array_fill(0,$this->size,array_fill(0,$this->size,false));
		$this->is_function = array_fill(0,$this->size,array_fill(0,$this->size,false));
	}
	private static function raw_modules(int $version): int {
		$result = (16 * $version + 128) * $version + 64;
		if($version >= 2):
			$num_align = intdiv($version,7) + 2;
			$result -= (25 * $num_align - 10) * $num_align - 55;
			if($version >= 7):
				$result -= 36;
			endif;
		endif;
		return $result;
	}
	private static function data_codewords(int $version,string $level): int {
		return intdiv(self::raw_modules($version),8) - self::ECC_PER_BLOCK[$level][$version] * self::NUM_BLOCKS[$level][$version];
	}
	private function build(array $bytes,int $capacity,int $count_bits): array {
//		bit stream: mode (byte), length, data, terminator, padding
		$bits = [];
		$append = function(int $value,int $length) use (&$bits): void {
			for($i = $length - 1;$i >= 0;$i--):
				$bits[] = ($value >> $i) & 1;
			endfor;
		};
		$append(0b0100,4);
		$append(count($bytes),$count_bits);
		foreach($bytes as $byte):
			$append($byte,8);
		endforeach;
		$append(0,min(4,$capacity * 8 - count($bits)));
		while(count($bits) % 8 !== 0):
			$bits[] = 0;
		endwhile;
		$data = [];
		for($i = 0;$i < count($bits);$i += 8):
			$value = 0;
			for($j = 0;$j < 8;$j++):
				$value = ($value << 1) | $bits[$i + $j];
			endfor;
			$data[] = $value;
		endfor;
		for($pad = 0xec;count($data) < $capacity;$pad ^= 0xec ^ 0x11):
			$data[] = $pad;
		endfor;
		$this->draw_function_patterns();
		$this->draw_codewords($this->add_ecc_and_interleave($data));
//		choose the mask with the lowest penalty
		$best_mask = 0;
		$best_penalty = PHP_INT_MAX;
		for($mask = 0;$mask < 8;$mask++):
			$this->apply_mask($mask);
			$this->draw_format_bits($mask);
			$penalty = $this->penalty_score();
			if($penalty < $best_penalty):
				$best_mask = $mask;
				$best_penalty = $penalty;
			endif;
			$this->apply_mask($mask);
		endfor;
		$this->apply_mask($best_mask);
		$this->draw_format_bits($best_mask);
		return $this->modules;
	}
	private static function init_tables(): void {
		if(self::$exp !== null):
			return;
		endif;
		self::$exp = [];
		self::$log = array_fill(0,256,0);
		$x = 1;
		for($i = 0;$i < 255;$i++):
			self::$exp[$i] = $x;
			self::$log[$x] = $i;
			$x <<= 1;
			if($x & 0x100):
				$x ^= 0x11d;
			endif;
		endfor;
		for($i = 255;$i < 512;$i++):
			self::$exp[$i] = self::$exp[$i - 255];
		endfor;
	}
	private static function gf_mul(int $a,int $b): int {
		if($a === 0 || $b === 0):
			return 0;
		endif;
		return self::$exp[self::$log[$a] + self::$log[$b]];
	}
	private static function rs_divisor(int $degree): array {
		$result = array_fill(0,$degree,0);
		$result[$degree - 1] = 1;
		$root = 1;
		for($i = 0;$i < $degree;$i++):
			for($j = 0;$j < $degree;$j++):
				$result[$j] = self::gf_mul($result[$j],$root);
				if($j + 1 < $degree):
					$result[$j] ^= $result[$j + 1];
				endif;
			endfor;
			$root = self::gf_mul($root,2);
		endfor;
		return $result;
	}
	private static function rs_remainder(array $data,array $divisor): array {
		$degree = count($divisor);
		$result = array_fill(0,$degree,0);
		foreach($data as $byte):
			$factor = $byte ^ array_shift($result);
			$result[] = 0;
			foreach($divisor as $i => $coefficient):
				$result[$i] ^= self::gf_mul($coefficient,$factor);
			endforeach;
		endforeach;
		return $result;
	}
	private function add_ecc_and_interleave(array $data): array {
		self::init_tables();
		$num_blocks = self::NUM_BLOCKS[$this->level][$this->version];
		$block_ecc_len = self::ECC_PER_BLOCK[$this->level][$this->version];
		$raw_codewords = intdiv(self::raw_modules($this->version),8);
		$num_short_blocks = $num_blocks - $raw_codewords % $num_blocks;
		$short_block_len = intdiv($raw_codewords,$num_blocks);
		$blocks = [];
		$divisor = self::rs_divisor($block_ecc_len);
		for($i = 0,$k = 0;$i < $num_blocks;$i++):
			$length = $short_block_len - $block_ecc_len + (($i < $num_short_blocks) ? 0 : 1);
			$block = array_slice($data,$k,$length);
			$k += $length;
			$ecc = self::rs_remainder($block,$divisor);
			if($i < $num_short_blocks):
				$block[] = 0;
			endif;
			$blocks[] = array_merge($block,$ecc);
		endfor;
		$result = [];
		for($i = 0;$i < $short_block_len + 1;$i++):
			foreach($blocks as $j => $block):
//				skip the padding byte in short blocks
				if($i !== $short_block_len - $block_ecc_len || $j >= $num_short_blocks):
					$result[] = $block[$i];
				endif;
			endforeach;
		endfor;
		return $result;
	}
	private function set_function(int $x,int $y,bool $dark): void {
		$this->modules[$y][$x] = $dark;
		$this->is_function[$y][$x] = true;
	}
	private function draw_function_patterns(): void {
		for($i = 0;$i < $this->size;$i++):
			$this->set_function(6,$i,$i % 2 === 0);
			$this->set_function($i,6,$i % 2 === 0);
		endfor;
		$this->draw_finder(3,3);
		$this->draw_finder($this->size - 4,3);
		$this->draw_finder(3,$this->size - 4);
		$positions = $this->alignment_positions();
		$count = count($positions);
		for($i = 0;$i < $count;$i++):
			for($j = 0;$j < $count;$j++):
				if(($i === 0 && $j === 0) || ($i === 0 && $j === $count - 1) || ($i === $count - 1 && $j === 0)):
					continue;
				endif;
				$this->draw_alignment($positions[$i],$positions[$j]);
			endfor;
		endfor;
		$this->draw_format_bits(0);
		$this->draw_version();
	}
	private function alignment_positions(): array {
		if($this->version === 1):
			return [];
		endif;
		$num_align = intdiv($this->version,7) + 2;
		$step = intdiv($this->version * 4 + $num_align * 2 + 1,$num_align * 2 - 2) * 2;
		$result = [6];
		for($position = $this->size - 7;count($result) < $num_align;$position -= $step):
			array_splice($result,1,0,[$position]);
		endfor;
		return $result;
	}
	private function draw_finder(int $x,int $y): void {
		for($dy = -4;$dy <= 4;$dy++):
			for($dx = -4;$dx <= 4;$dx++):
				$distance = max(abs($dx),abs($dy));
				$xx = $x + $dx;
				$yy = $y + $dy;
				if($xx >= 0 && $xx < $this->size && $yy >= 0 && $yy < $this->size):
					$this->set_function($xx,$yy,$distance !== 2 && $distance !== 4);
				endif;
			endfor;
		endfor;
	}
	private function draw_alignment(int $x,int $y): void {
		for($dy = -2;$dy <= 2;$dy++):
			for($dx = -2;$dx <= 2;$dx++):
				$this->set_function($x + $dx,$y + $dy,max(abs($dx),abs($dy)) !== 1);
			endfor;
		endfor;
	}
	private function draw_format_bits(int $mask): void {
		$data = (self::FORMAT_BITS[$this->level] << 3) | $mask;
		$rem = $data;
		for($i = 0;$i < 10;$i++):
			$rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
		endfor;
		$bits = (($data << 10) | $rem) ^ 0x5412;
		for($i = 0;$i <= 5;$i++):
			$this->set_function(8,$i,(($bits >> $i) & 1) !== 0);
		endfor;
		$this->set_function(8,7,(($bits >> 6) & 1) !== 0);
		$this->set_function(8,8,(($bits >> 7) & 1) !== 0);
		$this->set_function(7,8,(($bits >> 8) & 1) !== 0);
		for($i = 9;$i < 15;$i++):
			$this->set_function(14 - $i,8,(($bits >> $i) & 1) !== 0);
		endfor;
		for($i = 0;$i < 8;$i++):
			$this->set_function($this->size - 1 - $i,8,(($bits >> $i) & 1) !== 0);
		endfor;
		for($i = 8;$i < 15;$i++):
			$this->set_function(8,$this->size - 15 + $i,(($bits >> $i) & 1) !== 0);
		endfor;
		$this->set_function(8,$this->size - 8,true);
	}
	private function draw_version(): void {
		if($this->version < 7):
			return;
		endif;
		$rem = $this->version;
		for($i = 0;$i < 12;$i++):
			$rem = ($rem << 1) ^ (($rem >> 11) * 0x1f25);
		endfor;
		$bits = ($this->version << 12) | $rem;
		for($i = 0;$i < 18;$i++):
			$dark = (($bits >> $i) & 1) !== 0;
			$a = $this->size - 11 + $i % 3;
			$b = intdiv($i,3);
			$this->set_function($a,$b,$dark);
			$this->set_function($b,$a,$dark);
		endfor;
	}
	private function draw_codewords(array $data): void {
		$total_bits = count($data) * 8;
		$i = 0;
		for($right = $this->size - 1;$right >= 1;$right -= 2):
			if($right === 6):
				$right = 5;
			endif;
			for($vert = 0;$vert < $this->size;$vert++):
				for($j = 0;$j < 2;$j++):
					$x = $right - $j;
					$upward = (($right + 1) & 2) === 0;
					$y = $upward ? $this->size - 1 - $vert : $vert;
					if(!$this->is_function[$y][$x] && $i < $total_bits):
						$this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) !== 0;
						$i++;
					endif;
				endfor;
			endfor;
		endfor;
	}
	private function apply_mask(int $mask): void {
		for($y = 0;$y < $this->size;$y++):
			for($x = 0;$x < $this->size;$x++):
				switch($mask):
					case 0: $invert = ($x + $y) % 2 === 0; break;
					case 1: $invert = $y % 2 === 0; break;
					case 2: $invert = $x % 3 === 0; break;
					case 3: $invert = ($x + $y) % 3 === 0; break;
					case 4: $invert = (intdiv($x,3) + intdiv($y,2)) % 2 === 0; break;
					case 5: $invert = $x * $y % 2 + $x * $y % 3 === 0; break;
					case 6: $invert = ($x * $y % 2 + $x * $y % 3) % 2 === 0; break;
					default: $invert = (($x + $y) % 2 + $x * $y % 3) % 2 === 0; break;
				endswitch;
				if($invert && !$this->is_function[$y][$x]):
					$this->modules[$y][$x] = !$this->modules[$y][$x];
				endif;
			endfor;
		endfor;
	}
	private function penalty_score(): int {
		$result = 0;
		$size = $this->size;
		for($y = 0;$y < $size;$y++):
			$run_color = false;
			$run_x = 0;
			$history = [0,0,0,0,0,0,0];
			for($x = 0;$x < $size;$x++):
				if($this->modules[$y][$x] === $run_color):
					$run_x++;
					if($run_x === 5):
						$result += self::N1;
					elseif($run_x > 5):
						$result++;
					endif;
				else:
					$this->history_add($run_x,$history);
					if(!$run_color):
						$result += $this->history_count($history) * self::N3;
					endif;
					$run_color = $this->modules[$y][$x];
					$run_x = 1;
				endif;
			endfor;
			$result += $this->history_terminate($run_color,$run_x,$history) * self::N3;
		endfor;
		for($x = 0;$x < $size;$x++):
			$run_color = false;
			$run_y = 0;
			$history = [0,0,0,0,0,0,0];
			for($y = 0;$y < $size;$y++):
				if($this->modules[$y][$x] === $run_color):
					$run_y++;
					if($run_y === 5):
						$result += self::N1;
					elseif($run_y > 5):
						$result++;
					endif;
				else:
					$this->history_add($run_y,$history);
					if(!$run_color):
						$result += $this->history_count($history) * self::N3;
					endif;
					$run_color = $this->modules[$y][$x];
					$run_y = 1;
				endif;
			endfor;
			$result += $this->history_terminate($run_color,$run_y,$history) * self::N3;
		endfor;
		for($y = 0;$y < $size - 1;$y++):
			for($x = 0;$x < $size - 1;$x++):
				$color = $this->modules[$y][$x];
				if($color === $this->modules[$y][$x + 1] && $color === $this->modules[$y + 1][$x] && $color === $this->modules[$y + 1][$x + 1]):
					$result += self::N2;
				endif;
			endfor;
		endfor;
		$dark = 0;
		foreach($this->modules as $row):
			foreach($row as $module):
				if($module):
					$dark++;
				endif;
			endforeach;
		endforeach;
		$total = $size * $size;
		$k = intdiv(abs($dark * 20 - $total * 10) + $total - 1,$total) - 1;
		$result += $k * self::N4;
		return $result;
	}
	private function history_count(array $history): int {
		$n = $history[1];
		$core = $n > 0 && $history[2] === $n && $history[3] === $n * 3 && $history[4] === $n && $history[5] === $n;
		return (($core && $history[0] >= $n * 4 && $history[6] >= $n) ? 1 : 0)
			+ (($core && $history[6] >= $n * 4 && $history[0] >= $n) ? 1 : 0);
	}
	private function history_terminate(bool $run_color,int $run_length,array &$history): int {
		if($run_color):
			$this->history_add($run_length,$history);
			$run_length = 0;
		endif;
		$run_length += $this->size;
		$this->history_add($run_length,$history);
		return $this->history_count($history);
	}
	private function history_add(int $run_length,array &$history): void {
		if($history[0] === 0):
			$run_length += $this->size;
		endif;
		array_pop($history);
		array_unshift($history,$run_length);
	}
}
