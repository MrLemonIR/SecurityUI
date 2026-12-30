<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\security;

use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\player\Player;
use pocketmine\utils\Config;

final class SecurityManager{
    private Config $data;
    /** @var array<string, mixed> */
    private array $values = [];

    public function __construct(private SecurityPlugin $plugin){
        $file = $plugin->getDataFolder() . 'data.yml';
        if(!is_file($file)){
            $plugin->saveResource('data.yml');
        }
        $this->data = new Config($file, Config::YAML, []);
        $this->values = [
            'banned-names' => [],
            'banned-ips' => [],
            'whitelist' => [],
            'mutes' => [],
            'passwords' => [],
            'totp' => [],
            'alerts' => [],
        ];
        foreach(array_keys($this->values) as $key){
            $value = $this->data->get($key, $this->values[$key]);
            if(is_array($value)){
                $this->values[$key] = $value;
            }
        }
    }

    public function save() : void{
        foreach($this->values as $key => $value){
            $this->data->set($key, $value);
        }
        $this->data->save();
    }

    public function reload() : void{
        $this->data = new Config($this->plugin->getDataFolder() . 'data.yml', Config::YAML, []);
        foreach(array_keys($this->values) as $key){
            $value = $this->data->get($key, $this->values[$key]);
            if(is_array($value)){
                $this->values[$key] = $value;
            }
        }
    }

    /** @return string[] */
    private function listFromConfig(string $path) : array{
        $value = $this->plugin->getConfig()->getNested($path, []);
        if(!is_array($value)){
            return [];
        }
        $result = [];
        foreach($value as $item){
            if(is_string($item) && trim($item) !== ''){
                $result[] = strtolower(trim($item));
            }
        }
        return $result;
    }

    /** @return string[] */
    private function dataList(string $key) : array{
        $list = $this->values[$key] ?? [];
        if(!is_array($list)){
            return [];
        }
        $result = [];
        foreach($list as $item){
            if(is_string($item) && trim($item) !== ''){
                $result[] = strtolower(trim($item));
            }
        }
        return $result;
    }

    /** @param string[] $list */
    private function setDataList(string $key, array $list) : void{
        $this->values[$key] = array_values(array_unique($list));
    }

    /** @return string[] */
    public function getBannedNames() : array{
        return array_values(array_unique(array_merge($this->dataList('banned-names'), $this->listFromConfig('login.ban-list.names'))));
    }

    /** @return string[] */
    public function getBannedIps() : array{
        return array_values(array_unique(array_merge($this->dataList('banned-ips'), $this->listFromConfig('login.ban-list.ips'))));
    }

    public function isBannedName(string $name) : bool{
        return in_array(strtolower($name), $this->getBannedNames(), true);
    }

    public function isBannedIp(string $ip) : bool{
        return in_array(strtolower($ip), $this->getBannedIps(), true);
    }

    public function banName(string $name) : void{
        $list = $this->dataList('banned-names');
        $list[] = strtolower(trim($name));
        $this->setDataList('banned-names', $list);
        $this->save();
    }

    public function unbanName(string $name) : bool{
        $list = $this->dataList('banned-names');
        $needle = strtolower(trim($name));
        if(!in_array($needle, $list, true)){
            return false;
        }
        $this->setDataList('banned-names', array_values(array_filter($list, static fn(string $item) => $item !== $needle)));
        $this->save();
        return true;
    }

    public function banIp(string $ip) : void{
        $list = $this->dataList('banned-ips');
        $list[] = strtolower(trim($ip));
        $this->setDataList('banned-ips', $list);
        $this->save();
    }

    public function unbanIp(string $ip) : bool{
        $list = $this->dataList('banned-ips');
        $needle = strtolower(trim($ip));
        if(!in_array($needle, $list, true)){
            return false;
        }
        $this->setDataList('banned-ips', array_values(array_filter($list, static fn(string $item) => $item !== $needle)));
        $this->save();
        return true;
    }

    public function isWhitelistEnabled() : bool{
        return (bool) $this->plugin->getConfig()->getNested('login.whitelist.enabled', false);
    }

    /** @return string[] */
    public function getWhitelist() : array{
        return array_values(array_unique(array_merge($this->dataList('whitelist'), $this->listFromConfig('login.whitelist.names'))));
    }

    public function isWhitelisted(string $name) : bool{
        return in_array(strtolower($name), $this->getWhitelist(), true);
    }

    public function addWhitelist(string $name) : void{
        $list = $this->dataList('whitelist');
        $list[] = strtolower(trim($name));
        $this->setDataList('whitelist', $list);
        $this->save();
    }

    public function removeWhitelist(string $name) : bool{
        $list = $this->dataList('whitelist');
        $needle = strtolower(trim($name));
        if(!in_array($needle, $list, true)){
            return false;
        }
        $this->setDataList('whitelist', array_values(array_filter($list, static fn(string $item) => $item !== $needle)));
        $this->save();
        return true;
    }

    public function isMuted(string $name) : bool{
        $mutes = $this->values['mutes'] ?? [];
        if(!is_array($mutes)){
            return false;
        }
        $until = $mutes[strtolower($name)] ?? null;
        if(!is_numeric($until)){
            return false;
        }
        if((int) $until <= time()){
            unset($mutes[strtolower($name)]);
            $this->values['mutes'] = $mutes;
            return false;
        }
        return true;
    }

    public function getMuteRemaining(string $name) : int{
        $mutes = $this->values['mutes'] ?? [];
        if(!is_array($mutes)){
            return 0;
        }
        $until = $mutes[strtolower($name)] ?? 0;
        return is_numeric($until) ? max(0, (int) $until - time()) : 0;
    }

    public function mute(string $name, int $seconds) : void{
        $mutes = $this->values['mutes'] ?? [];
        if(!is_array($mutes)){
            $mutes = [];
        }
        $mutes[strtolower($name)] = time() + max(1, $seconds);
        $this->values['mutes'] = $mutes;
        $this->save();
    }

    public function unmute(string $name) : void{
        $mutes = $this->values['mutes'] ?? [];
        if(is_array($mutes)){
            unset($mutes[strtolower($name)]);
            $this->values['mutes'] = $mutes;
            $this->save();
        }
    }

    public function hasPassword(string $name) : bool{
        $passwords = $this->values['passwords'] ?? [];
        return is_array($passwords) && isset($passwords[strtolower($name)]) && is_string($passwords[strtolower($name)]);
    }

    public function setPassword(string $name, string $password) : void{
        $passwords = $this->values['passwords'] ?? [];
        if(!is_array($passwords)){
            $passwords = [];
        }
        $passwords[strtolower($name)] = password_hash($password, PASSWORD_DEFAULT);
        $this->values['passwords'] = $passwords;
        $this->save();
    }

    public function checkPassword(string $name, string $password) : bool{
        $passwords = $this->values['passwords'] ?? [];
        if(!is_array($passwords)){
            return false;
        }
        $hash = $passwords[strtolower($name)] ?? null;
        return is_string($hash) && password_verify($password, $hash);
    }

    public function getTotpSecret(string $name) : ?string{
        $secrets = $this->values['totp'] ?? [];
        if(!is_array($secrets)){
            return null;
        }
        $secret = $secrets[strtolower($name)] ?? null;
        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    public function setTotpSecret(string $name, string $secret) : void{
        $secrets = $this->values['totp'] ?? [];
        if(!is_array($secrets)){
            $secrets = [];
        }
        $secrets[strtolower($name)] = $secret;
        $this->values['totp'] = $secrets;
        $this->save();
    }

    public function getViolations(string $name) : array{
        $violations = $this->values['violations'] ?? [];
        if(!is_array($violations)){
            return [];
        }
        $data = $violations[strtolower($name)] ?? [];
        return is_array($data) ? $data : [];
    }

    /** @param string[] $data */
    public function setViolations(string $name, array $data) : void{
        $violations = $this->values['violations'] ?? [];
        if(!is_array($violations)){
            $violations = [];
        }
        if(count($data) === 0){
            unset($violations[strtolower($name)]);
        } else {
            $violations[strtolower($name)] = $data;
        }
        $this->values['violations'] = $violations;
    }

    public function addAlert(string $player, string $type, string $detail) : void{
        $alerts = $this->values['alerts'] ?? [];
        if(!is_array($alerts)){
            $alerts = [];
        }
        $alerts[] = [
            'time' => date('H:i:s'),
            'player' => $player,
            'type' => $type,
            'detail' => $detail,
        ];
        if(count($alerts) > 100){
            $alerts = array_slice($alerts, -100);
        }
        $this->values['alerts'] = array_values($alerts);
    }

    /**
     * @return array<int, array{time: string, player: string, type: string, detail: string}>
     */
    public function getAlerts(int $limit = 15) : array{
        $alerts = $this->values['alerts'] ?? [];
        if(!is_array($alerts)){
            return [];
        }
        $result = [];
        foreach(array_slice(array_reverse($alerts), 0, $limit) as $alert){
            if(!is_array($alert)){
                continue;
            }
            $result[] = [
                'time' => (string) ($alert['time'] ?? ''),
                'player' => (string) ($alert['player'] ?? ''),
                'type' => (string) ($alert['type'] ?? ''),
                'detail' => (string) ($alert['detail'] ?? ''),
            ];
        }
        return $result;
    }

    /**
     * @return Player[]
     */
    public function getStaffOnline() : array{
        $result = [];
        foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
            if($player->hasPermission('security.staff')){
                $result[] = $player;
            }
        }
        return $result;
    }

    public function alertStaff(string $player, string $type, string $detail) : void{
        $this->addAlert($player, $type, $detail);
        if(!(bool) $this->plugin->getConfig()->getNested('anticheat.alert-staff', true)){
            return;
        }
        $msg = $this->plugin->getMsg();
        foreach($this->getStaffOnline() as $staff){
            $staff->sendMessage($msg->getForLang($msg->langOf($staff), 'alert.format', [
                'player' => $player,
                'type' => $type,
                'detail' => $detail,
            ]));
        }
    }
}
