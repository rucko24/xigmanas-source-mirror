<?php
/*
	totp_account.php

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
 *	Two-factor settings of the WebGUI accounts.
 *
 *	The data is kept in its own part of the configuration, $config['access']['totp'],
 *	one entry per account (tag u<uid>), and not inside the user records. The page
 *	Access > Users rewrites those records and would silently drop the entry.
 *
 *	An entry holds: name (the login name, so an entry is not inherited by a new user
 *	that reuses the id), enable ('1'), secret (encrypted, see totp_vault) and
 *	recovery (hashes of the unused recovery codes, separated by commas).
 *
 *	The built-in administrator has the user id 0.
 */
class totp_account {
	private array $config;
	private string $key_file;
	private totp_state $state;
	private $persist;
	private $mount_rw;
	private $mount_ro;
/**
 *	@param array $config The configuration array, kept by reference.
 *	@param string $key_file Path of the key file.
 *	@param totp_state $state Runtime state (last accepted counter).
 *	@param callable $persist Saves the configuration (write_config).
 *	@param callable|null $mount_rw Makes the key file location writable.
 *	@param callable|null $mount_ro Makes it read-only again.
 */
	public function __construct(array &$config,string $key_file,totp_state $state,callable $persist,?callable $mount_rw = null,?callable $mount_ro = null) {
		$this->config = &$config;
		$this->key_file = $key_file;
		$this->state = $state;
		$this->persist = $persist;
		$this->mount_rw = $mount_rw;
		$this->mount_ro = $mount_ro;
	}
/**
 *	Create the object for the running WebGUI, with the global configuration and
 *	the standard locations of the key file and the state file.
 *	@return self
 */
	public static function from_globals(): self {
		global $config,$g;

		return new self(
			$config,
			$g['cf_conf_path'] . DIRECTORY_SEPARATOR . 'totp.key',
			totp_state::from_config($g['varrun_path'] . DIRECTORY_SEPARATOR . 'totp_state.json',$config),
			'write_config',
			'conf_mount_rw',
			'conf_mount_ro'
		);
	}
	private static function entry_key(string $uid): ?string {
		return ctype_digit($uid) ? 'u' . $uid : null;
	}
	private static function context(string $uid,string $name): string {
		return 'totp|' . $uid . '|' . $name;
	}
	private function save(): void {
		($this->persist)();
	}
/**
 *	The stored entry of an account.
 *	@return array|null null if there is none, or if it belongs to another login name.
 */
	public function get_entry(string $uid,string $name): ?array {
		$key = self::entry_key($uid);
		if($key === null):
			return null;
		endif;
		$entry = $this->config['access']['totp'][$key] ?? null;
		if(!is_array($entry) || ($entry['name'] ?? null) !== $name):
			return null;
		endif;
		return $entry;
	}
	public function is_enabled(string $uid,string $name): bool {
		$entry = $this->get_entry($uid,$name);
		return $entry !== null && ($entry['enable'] ?? '') === '1';
	}
	private function recovery_hashes(?array $entry): array {
		$text = $entry['recovery'] ?? '';
		if(!is_string($text) || $text === ''):
			return [];
		endif;
		return explode(',',$text);
	}
	public function recovery_count(string $uid,string $name): int {
		return count($this->recovery_hashes($this->get_entry($uid,$name)));
	}
/**
 *	Can the secret of the account be decrypted? False if the key file is missing
 *	or does not match, for example after a configuration was restored on another system.
 */
	public function is_readable(string $uid,string $name): bool {
		return $this->read_secret($uid,$name) !== null;
	}
	private function read_secret(string $uid,string $name): ?string {
		$entry = $this->get_entry($uid,$name);
		if($entry === null || !is_string($entry['secret'] ?? null)):
			return null;
		endif;
		$key = totp_vault::load_key($this->key_file,false);
		if($key === null):
			return null;
		endif;
		return totp_vault::decrypt($entry['secret'],$key,self::context($uid,$name));
	}
/**
 *	Turn two-factor on for an account.
 *	@param string $uid
 *	@param string $name Login name.
 *	@param string $secret Base32 secret that the user has already confirmed with a valid code.
 *	@return array|null The recovery codes in clear text (show them once), or null on failure.
 */
	private function load_key_for_write(): ?string {
		if($this->mount_rw !== null):
			($this->mount_rw)();
		endif;
		$key = totp_vault::load_key($this->key_file,true);
		if($this->mount_ro !== null):
			($this->mount_ro)();
		endif;
		return $key;
	}
	public function activate(string $uid,string $name,string $secret): ?array {
		$key_name = self::entry_key($uid);
		$key = ($key_name === null) ? null : $this->load_key_for_write();
		$encrypted = ($key === null) ? null : totp_vault::encrypt($secret,$key,self::context($uid,$name));
		if($encrypted === null):
			return null;
		endif;
		$codes = totp_vault::create_recovery_codes();
//		the 'access' branch can be an empty tag (a string) in a configuration, make sure it is an array
		$branch = &arr::make_branch($this->config,'access','totp');
		$branch[$key_name] = [
			'name' => $name,
			'enable' => '1',
			'secret' => $encrypted,
			'recovery' => implode(',',$codes['hashes'])
		];
		unset($branch);
		$this->save();
		return $codes['plain'];
	}
/**
 *	Remove the two-factor entry of an account from the configuration array.
 *	The caller saves the configuration.
 *	@return bool True if there was an entry.
 */
	public function remove_entry(string $uid): bool {
		$key = self::entry_key($uid);
		if($key !== null && isset($this->config['access']['totp'][$key])):
			unset($this->config['access']['totp'][$key]);
			return true;
		endif;
		return false;
	}
/**
 *	Turn two-factor off for an account and forget its secret.
 */
	public function deactivate(string $uid): void {
		if($this->remove_entry($uid)):
			$this->save();
		endif;
	}
/**
 *	Replace all recovery codes of an account with new ones.
 *	@return array|null The new codes in clear text, or null if two-factor is not enabled.
 */
	public function regenerate_recovery(string $uid,string $name): ?array {
		if(!$this->is_enabled($uid,$name)):
			return null;
		endif;
		$codes = totp_vault::create_recovery_codes();
		$this->config['access']['totp'][self::entry_key($uid)]['recovery'] = implode(',',$codes['hashes']);
		$this->save();
		return $codes['plain'];
	}
/**
 *	Check the second factor of a login.
 *	@param string $uid
 *	@param string $name Login name.
 *	@param string $input A TOTP code or a recovery code.
 *	@param int|null $time Unix time, null for now.
 *	@return string|null 'totp', 'recovery' (that code is now used up), or null if the input is not valid.
 */
	public function check_code(string $uid,string $name,string $input,?int $time = null): ?string {
		$entry = $this->get_entry($uid,$name);
		if($entry === null || ($entry['enable'] ?? '') !== '1'):
			return null;
		endif;
		if($this->check_totp($uid,$name,$input,$time)):
			return 'totp';
		endif;
//		recovery codes still work when the secret cannot be read
		return $this->use_recovery_code($uid,$entry,$input) ? 'recovery' : null;
	}
/**
 *	Check a TOTP code. A code that was already accepted is refused.
 */
	private function check_totp(string $uid,string $name,string $input,?int $time): bool {
		$secret = $this->read_secret($uid,$name);
		if($secret === null):
			return false;
		endif;
		$account = 'u' . $uid;
		$counter = totp::verify($secret,$input,$this->state->last_counter($account),1,$time);
		if($counter !== null):
			$this->state->set_last_counter($account,$counter);
		endif;
		return $counter !== null;
	}
/**
 *	Check a recovery code. The code is used up and the configuration is saved.
 */
	private function use_recovery_code(string $uid,array $entry,string $input): bool {
		$hashes = $this->recovery_hashes($entry);
		$index = totp_vault::find_recovery_code($input,$hashes);
		if($index === null):
			return false;
		endif;
		unset($hashes[$index]);
		$this->config['access']['totp'][self::entry_key($uid)]['recovery'] = implode(',',$hashes);
		$this->save();
		return true;
	}
/**
 *	Remove the entries whose secret cannot be decrypted with the key of this system.
 *	Used after a configuration was restored: entries from another system are useless here.
 *	The caller saves the configuration.
 *	@return int Number of entries removed.
 */
	public function drop_unreadable(): int {
		$removed = 0;
		$entries = $this->config['access']['totp'] ?? null;
		if(!is_array($entries)):
			return 0;
		endif;
		$key = totp_vault::load_key($this->key_file,false);
		foreach($entries as $key_name => $entry):
			$uid = substr((string)$key_name,1);
			$readable = false;
			if($key !== null && is_array($entry) && is_string($entry['secret'] ?? null) && is_string($entry['name'] ?? null) && ctype_digit($uid)):
				$readable = totp_vault::decrypt($entry['secret'],$key,self::context($uid,$entry['name'])) !== null;
			endif;
			if(!$readable):
				unset($this->config['access']['totp'][$key_name]);
				$removed++;
			endif;
		endforeach;
		return $removed;
	}
}
