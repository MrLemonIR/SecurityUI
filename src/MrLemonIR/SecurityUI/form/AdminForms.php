<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\form;

use jojoe77777\FormAPI\CustomForm;
use jojoe77777\FormAPI\SimpleForm;
use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\player\Player;

final class AdminForms{
    public function __construct(private SecurityPlugin $plugin){}

    private function canAdmin(Player $player) : bool{
        if(!$player->hasPermission('security.admin')){
            $this->plugin->getMsg()->send($player, 'general.no-permission');
            return false;
        }
        return true;
    }

    public function openPanel(Player $player) : void{
        if(!$this->canAdmin($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $manager = $this->plugin->getSecurityManager();
        $form = new SimpleForm(function(Player $player, mixed $data) : void{
            if(!is_int($data) || !$this->canAdmin($player)){
                return;
            }
            match($data){
                0 => $this->openAlerts($player),
                1 => $this->openPlayers($player),
                2 => $this->openWhitelist($player),
                3 => $this->openBans($player),
                4 => $this->openConfigEditor($player),
                5 => $this->reload($player),
                default => null,
            };
        });
        $form->setTitle($msg->text($player, 'panel.title'));
        $form->setContent($msg->text($player, 'panel.content', [
            'online' => count($this->plugin->getServer()->getOnlinePlayers()),
            'banned' => count($manager->getBannedNames()) + count($manager->getBannedIps()),
            'whitelist' => $manager->isWhitelistEnabled() ? $msg->text($player, 'panel.on') : $msg->text($player, 'panel.off'),
        ]));
        $form->addButton($msg->text($player, 'panel.alerts'));
        $form->addButton($msg->text($player, 'panel.players'));
        $form->addButton($msg->text($player, 'panel.whitelist'));
        $form->addButton($msg->text($player, 'panel.bans'));
        $form->addButton($msg->text($player, 'panel.config'));
        $form->addButton($msg->text($player, 'panel.reload'));
        $form->addButton($msg->text($player, 'panel.close'));
        $player->sendForm($form);
    }

    private function reload(Player $player) : void{
        $this->plugin->reloadAll();
        $this->plugin->getMsg()->send($player, 'general.reloaded');
        $this->openPanel($player);
    }

    public function openAlerts(Player $player) : void{
        if(!$this->canAdmin($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $alerts = $this->plugin->getSecurityManager()->getAlerts(15);
        $lines = [];
        foreach($alerts as $alert){
            $lines[] = $msg->text($player, 'panel.alert-line', [
                'time' => $alert['time'],
                'player' => $alert['player'],
                'type' => $alert['type'],
                'detail' => $alert['detail'],
            ]);
        }
        $form = new SimpleForm(function(Player $player, mixed $data) : void{
            if($data !== null){
                $this->openPanel($player);
            }
        });
        $form->setTitle($msg->text($player, 'panel.alerts-title'));
        $form->setContent(count($lines) > 0 ? implode("\n", $lines) : $msg->text($player, 'panel.no-alerts'));
        $form->addButton($msg->text($player, 'general.back'));
        $player->sendForm($form);
    }

    private function openPlayers(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $players = array_values($this->plugin->getServer()->getOnlinePlayers());
        $form = new SimpleForm(function(Player $player, mixed $data) use ($players) : void{
            if(!is_int($data) || !$this->canAdmin($player)){
                return;
            }
            $target = $players[$data] ?? null;
            if($target === null){
                $this->openPanel($player);
                return;
            }
            $this->openPlayerActions($player, $target->getName());
        });
        $form->setTitle($msg->text($player, 'panel.players-title'));
        $form->setContent($msg->text($player, 'panel.players-content'));
        foreach($players as $online){
            $form->addButton($online->getName() . "\n" . $online->getNetworkSession()->getIp());
        }
        $form->addButton($msg->text($player, 'general.back'));
        $player->sendForm($form);
    }

    private function openPlayerActions(Player $player, string $targetName) : void{
        $msg = $this->plugin->getMsg();
        $form = new SimpleForm(function(Player $player, mixed $data) use ($targetName) : void{
            if(!is_int($data) || !$this->canAdmin($player)){
                return;
            }
            $msg = $this->plugin->getMsg();
            $manager = $this->plugin->getSecurityManager();
            $target = $this->plugin->getServer()->getPlayerExact($targetName);
            switch($data){
                case 0:
                    if($target !== null){
                        $target->kick($msg->text($player, 'panel.kicked-by-admin'));
                    }
                    $msg->send($player, 'panel.action-done');
                    break;
                case 1:
                case 2:
                case 3:
                    $seconds = $data === 1 ? 300 : ($data === 2 ? 1800 : 3600);
                    $manager->mute($targetName, $seconds);
                    if($target !== null){
                        $msg->send($target, 'chat.muted', ['seconds' => $seconds]);
                    }
                    $msg->send($player, 'panel.muted', ['player' => $targetName, 'seconds' => $seconds]);
                    break;
                case 4:
                    $manager->unmute($targetName);
                    $msg->send($player, 'panel.unmuted', ['player' => $targetName]);
                    break;
                case 5:
                    $manager->banName($targetName);
                    if($target !== null){
                        $target->kick($msg->text($target, 'login.kicked-banned'));
                    }
                    $msg->send($player, 'panel.banned', ['value' => $targetName]);
                    break;
                case 6:
                    $ip = $target !== null ? $target->getNetworkSession()->getIp() : '';
                    if($ip !== ''){
                        $manager->banIp($ip);
                        if($target !== null){
                            $target->kick($msg->text($target, 'login.kicked-ip'));
                        }
                        $msg->send($player, 'panel.banned', ['value' => $ip]);
                    }
                    break;
                case 7:
                    $this->openViolations($player, $targetName);
                    return;
                default:
                    $this->openPlayers($player);
                    return;
            }
            $this->openPlayerActions($player, $targetName);
        });
        $form->setTitle($msg->text($player, 'panel.player-actions-title', ['player' => $targetName]));
        $form->setContent($msg->text($player, 'panel.player-actions-content', ['player' => $targetName]));
        $form->addButton($msg->text($player, 'action.kick'));
        $form->addButton($msg->text($player, 'action.mute5'));
        $form->addButton($msg->text($player, 'action.mute30'));
        $form->addButton($msg->text($player, 'action.mute60'));
        $form->addButton($msg->text($player, 'action.unmute'));
        $form->addButton($msg->text($player, 'action.ban-name'));
        $form->addButton($msg->text($player, 'action.ban-ip'));
        $form->addButton($msg->text($player, 'action.violations'));
        $form->addButton($msg->text($player, 'general.back'));
        $player->sendForm($form);
    }

    private function openViolations(Player $player, string $targetName) : void{
        $msg = $this->plugin->getMsg();
        $violations = $this->plugin->getSecurityManager()->getViolations(strtolower($targetName));
        $lines = [];
        foreach($violations as $check => $entry){
            if(is_array($entry)){
                $lines[] = $msg->text($player, 'panel.violations-line', [
                    'check' => (string) $check,
                    'count' => (int) ($entry['count'] ?? 0),
                ]);
            }
        }
        $form = new SimpleForm(function(Player $player, mixed $data) use ($targetName) : void{
            if($data !== null){
                $this->openPlayerActions($player, $targetName);
            }
        });
        $form->setTitle($msg->text($player, 'panel.violations-title'));
        $form->setContent(count($lines) > 0 ? implode("\n", $lines) : $msg->text($player, 'panel.no-violations'));
        $form->addButton($msg->text($player, 'general.back'));
        $player->sendForm($form);
    }

    private function openWhitelist(Player $player) : void{
        if(!$this->canAdmin($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $manager = $this->plugin->getSecurityManager();
        $list = $manager->getWhitelist();
        $form = new SimpleForm(function(Player $player, mixed $data) : void{
            if(!is_int($data) || !$this->canAdmin($player)){
                return;
            }
            $manager = $this->plugin->getSecurityManager();
            switch($data){
                case 0:
                    $this->openWhitelistAdd($player);
                    return;
                case 1:
                    $this->openWhitelistRemove($player);
                    return;
                case 2:
                    $this->plugin->getConfig()->setNested('login.whitelist.enabled', !$manager->isWhitelistEnabled());
                    $this->plugin->getConfig()->save();
                    $this->plugin->getMsg()->send($player, 'panel.whitelist-toggled', [
                        'state' => !$manager->isWhitelistEnabled() ? $this->plugin->getMsg()->text($player, 'panel.on') : $this->plugin->getMsg()->text($player, 'panel.off'),
                    ]);
                    $this->openWhitelist($player);
                    return;
                default:
                    $this->openPanel($player);
                    return;
            }
        });
        $form->setTitle($msg->text($player, 'panel.whitelist-title'));
        $content = $msg->text($player, 'panel.whitelist-status', [
            'state' => $manager->isWhitelistEnabled() ? $msg->text($player, 'panel.on') : $msg->text($player, 'panel.off'),
        ]);
        $content .= "\n" . (count($list) > 0 ? implode(', ', $list) : $msg->text($player, 'panel.whitelist-empty'));
        $form->setContent($content);
        $form->addButton($msg->text($player, 'panel.whitelist-add'));
        $form->addButton($msg->text($player, 'panel.whitelist-remove'));
        $form->addButton($msg->text($player, 'panel.whitelist-toggle'));
        $form->addButton($msg->text($player, 'general.back'));
        $player->sendForm($form);
    }

    private function openWhitelistAdd(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $form = new CustomForm(function(Player $player, mixed $data) : void{
            if(!is_array($data) || !$this->canAdmin($player)){
                return;
            }
            $name = trim((string) ($data[0] ?? ''));
            if($name !== ''){
                $this->plugin->getSecurityManager()->addWhitelist($name);
                $this->plugin->getMsg()->send($player, 'panel.whitelist-added', ['player' => $name]);
            }
            $this->openWhitelist($player);
        });
        $form->setTitle($msg->text($player, 'panel.whitelist-add'));
        $form->addInput($msg->text($player, 'panel.field-name'));
        $player->sendForm($form);
    }

    private function openWhitelistRemove(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $list = $this->plugin->getSecurityManager()->getWhitelist();
        $form = new SimpleForm(function(Player $player, mixed $data) use ($list) : void{
            if(!is_int($data) || !$this->canAdmin($player)){
                return;
            }
            $name = $list[$data] ?? null;
            if($name !== null && $this->plugin->getSecurityManager()->removeWhitelist($name)){
                $this->plugin->getMsg()->send($player, 'panel.whitelist-removed', ['player' => $name]);
            }
            $this->openWhitelist($player);
        });
        $form->setTitle($msg->text($player, 'panel.whitelist-remove'));
        foreach($list as $name){
            $form->addButton($name);
        }
        $form->addButton($msg->text($player, 'general.back'));
        $player->sendForm($form);
    }

    private function openBans(Player $player) : void{
        if(!$this->canAdmin($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $manager = $this->plugin->getSecurityManager();
        $form = new SimpleForm(function(Player $player, mixed $data) : void{
            if(!is_int($data) || !$this->canAdmin($player)){
                return;
            }
            match($data){
                0 => $this->openBanAdd($player, 'name'),
                1 => $this->openBanAdd($player, 'ip'),
                2 => $this->openBanRemove($player, 'name'),
                3 => $this->openBanRemove($player, 'ip'),
                default => $this->openPanel($player),
            };
        });
        $form->setTitle($msg->text($player, 'panel.bans-title'));
        $form->setContent($msg->text($player, 'panel.bans-content', [
            'names' => count($manager->getBannedNames()) > 0 ? implode(', ', $manager->getBannedNames()) : $msg->text($player, 'panel.none'),
            'ips' => count($manager->getBannedIps()) > 0 ? implode(', ', $manager->getBannedIps()) : $msg->text($player, 'panel.none'),
        ]));
        $form->addButton($msg->text($player, 'panel.bans-add-name'));
        $form->addButton($msg->text($player, 'panel.bans-add-ip'));
        $form->addButton($msg->text($player, 'panel.bans-remove-name'));
        $form->addButton($msg->text($player, 'panel.bans-remove-ip'));
        $form->addButton($msg->text($player, 'general.back'));
        $player->sendForm($form);
    }

    private function openBanAdd(Player $player, string $type) : void{
        $msg = $this->plugin->getMsg();
        $form = new CustomForm(function(Player $player, mixed $data) use ($type) : void{
            if(!is_array($data) || !$this->canAdmin($player)){
                return;
            }
            $value = trim((string) ($data[0] ?? ''));
            $manager = $this->plugin->getSecurityManager();
            if($value !== ''){
                if($type === 'name'){
                    $manager->banName($value);
                } else {
                    $manager->banIp($value);
                }
                $this->plugin->getMsg()->send($player, 'panel.banned', ['value' => $value]);
            }
            $this->openBans($player);
        });
        $form->setTitle($msg->text($player, $type === 'name' ? 'panel.bans-add-name' : 'panel.bans-add-ip'));
        $form->addInput($msg->text($player, $type === 'name' ? 'panel.field-name' : 'panel.field-ip'));
        $player->sendForm($form);
    }

    private function openBanRemove(Player $player, string $type) : void{
        $msg = $this->plugin->getMsg();
        $manager = $this->plugin->getSecurityManager();
        $list = $type === 'name' ? $manager->getBannedNames() : $manager->getBannedIps();
        $form = new SimpleForm(function(Player $player, mixed $data) use ($list, $type) : void{
            if(!is_int($data) || !$this->canAdmin($player)){
                return;
            }
            $value = $list[$data] ?? null;
            $manager = $this->plugin->getSecurityManager();
            if($value !== null){
                $removed = $type === 'name' ? $manager->unbanName($value) : $manager->unbanIp($value);
                $this->plugin->getMsg()->send($player, $removed ? 'panel.unbanned' : 'panel.bans-not-found', ['value' => $value]);
            }
            $this->openBans($player);
        });
        $form->setTitle($msg->text($player, $type === 'name' ? 'panel.bans-remove-name' : 'panel.bans-remove-ip'));
        foreach($list as $value){
            $form->addButton($value);
        }
        $form->addButton($msg->text($player, 'general.back'));
        $player->sendForm($form);
    }

    public function openConfigEditor(Player $player) : void{
        if(!$this->canAdmin($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $cfg = $this->plugin->getConfig();
        $get = static function(string $path, mixed $default) use ($cfg) : mixed{
            return $cfg->getNested($path, $default);
        };
        $form = new CustomForm(function(Player $player, mixed $data) use ($cfg) : void{
            if(!is_array($data) || !$this->canAdmin($player)){
                return;
            }
            $set = static function(string $path, mixed $value) use ($cfg) : void{
                $cfg->setNested($path, $value);
            };
            $set('language', ((int) ($data[0] ?? 0)) === 1 ? 'fa' : 'en');
            $set('auto-language', (bool) ($data[1] ?? true));
            $set('login.enabled', (bool) ($data[2] ?? true));
            $set('login.timeout', (int) ($data[3] ?? 60));
            $set('login.password-min-length', (int) ($data[4] ?? 4));
            $set('login.staff-2fa', (bool) ($data[5] ?? true));
            $set('login.max-attempts', (int) ($data[6] ?? 3));
            $set('login.vpn-check.enabled', (bool) ($data[7] ?? false));
            $set('login.vpn-check.api-url', (string) ($data[8] ?? ''));
            $set('login.vpn-check.block-on-error', (bool) ($data[9] ?? false));
            $set('login.whitelist.enabled', (bool) ($data[10] ?? false));
            $set('chat.xss-filter', (bool) ($data[11] ?? true));
            $set('chat.link-filter', (bool) ($data[12] ?? true));
            $set('chat.anti-spam.enabled', (bool) ($data[13] ?? true));
            $set('chat.anti-spam.max-messages', (int) ($data[14] ?? 3));
            $set('chat.anti-spam.mute-seconds', (int) ($data[15] ?? 30));
            $set('chat.command-flood.enabled', (bool) ($data[16] ?? true));
            $set('chat.command-flood.max-commands', (int) ($data[17] ?? 4));
            $set('anticheat.enabled', (bool) ($data[18] ?? true));
            $set('anticheat.alert-staff', (bool) ($data[19] ?? true));
            $set('anticheat.violation-decay-seconds', (int) ($data[20] ?? 30));
            $set('anticheat.kick-after', (int) ($data[21] ?? 12));
            $set('anticheat.checks.speed.enabled', (bool) ($data[22] ?? true));
            $set('anticheat.checks.speed.max-blocks-per-second', (float) ($data[23] ?? 8));
            $set('anticheat.checks.fly.enabled', (bool) ($data[24] ?? true));
            $set('anticheat.checks.fly.max-air-seconds', (float) ($data[25] ?? 3));
            $set('anticheat.checks.reach.enabled', (bool) ($data[26] ?? true));
            $set('anticheat.checks.reach.max-distance', (float) ($data[27] ?? 4));
            $set('anticheat.checks.killaura.enabled', (bool) ($data[28] ?? true));
            $set('anticheat.checks.killaura.max-hits-per-second', (float) ($data[29] ?? 8));
            $set('anticheat.checks.killaura.max-angle', (float) ($data[30] ?? 120));
            $set('anticheat.checks.nuker.enabled', (bool) ($data[31] ?? true));
            $set('anticheat.checks.nuker.max-blocks-per-second', (float) ($data[32] ?? 8));
            $set('anticheat.checks.scaffolding.enabled', (bool) ($data[33] ?? true));
            $set('anticheat.checks.scaffolding.max-blocks-per-second', (float) ($data[34] ?? 7));
            $set('anticheat.checks.fastbreak.enabled', (bool) ($data[35] ?? true));
            $set('anticheat.checks.fastbreak.min-break-millis', (float) ($data[36] ?? 25));
            $cfg->save();
            $this->plugin->getMsg()->send($player, 'panel.config-saved');
            $this->openPanel($player);
        });
        $form->setTitle($msg->text($player, 'panel.config-title'));
        $form->addDropdown($msg->text($player, 'cfg.language'), ['English', 'فارسی'], $get('language', 'en') === 'fa' ? 1 : 0);
        $form->addToggle($msg->text($player, 'cfg.auto-language'), (bool) $get('auto-language', true));
        $form->addToggle($msg->text($player, 'cfg.login-enabled'), (bool) $get('login.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.login-timeout'), 10, 300, 5, (int) $get('login.timeout', 60));
        $form->addSlider($msg->text($player, 'cfg.password-min'), 4, 32, 1, (int) $get('login.password-min-length', 4));
        $form->addToggle($msg->text($player, 'cfg.staff-2fa'), (bool) $get('login.staff-2fa', true));
        $form->addSlider($msg->text($player, 'cfg.max-attempts'), 1, 10, 1, (int) $get('login.max-attempts', 3));
        $form->addToggle($msg->text($player, 'cfg.vpn-enabled'), (bool) $get('login.vpn-check.enabled', false));
        $form->addInput($msg->text($player, 'cfg.vpn-url'), 'https://example.com/vpn?ip={ip}', (string) $get('login.vpn-check.api-url', ''));
        $form->addToggle($msg->text($player, 'cfg.vpn-block-error'), (bool) $get('login.vpn-check.block-on-error', false));
        $form->addToggle($msg->text($player, 'cfg.whitelist-enabled'), (bool) $get('login.whitelist.enabled', false));
        $form->addToggle($msg->text($player, 'cfg.xss-filter'), (bool) $get('chat.xss-filter', true));
        $form->addToggle($msg->text($player, 'cfg.link-filter'), (bool) $get('chat.link-filter', true));
        $form->addToggle($msg->text($player, 'cfg.antispam-enabled'), (bool) $get('chat.anti-spam.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.antispam-max'), 1, 20, 1, (int) $get('chat.anti-spam.max-messages', 3));
        $form->addSlider($msg->text($player, 'cfg.antispam-mute'), 5, 600, 5, (int) $get('chat.anti-spam.mute-seconds', 30));
        $form->addToggle($msg->text($player, 'cfg.cmdflood-enabled'), (bool) $get('chat.command-flood.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.cmdflood-max'), 1, 20, 1, (int) $get('chat.command-flood.max-commands', 4));
        $form->addToggle($msg->text($player, 'cfg.ac-enabled'), (bool) $get('anticheat.enabled', true));
        $form->addToggle($msg->text($player, 'cfg.ac-alert'), (bool) $get('anticheat.alert-staff', true));
        $form->addSlider($msg->text($player, 'cfg.ac-decay'), 5, 300, 5, (int) $get('anticheat.violation-decay-seconds', 30));
        $form->addSlider($msg->text($player, 'cfg.ac-kick-after'), 1, 50, 1, (int) $get('anticheat.kick-after', 12));
        $form->addToggle($msg->text($player, 'cfg.check-speed'), (bool) $get('anticheat.checks.speed.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.speed-max'), 3, 20, 1, (int) round((float) $get('anticheat.checks.speed.max-blocks-per-second', 7.5)));
        $form->addToggle($msg->text($player, 'cfg.check-fly'), (bool) $get('anticheat.checks.fly.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.fly-max-air'), 1, 10, 1, (int) round((float) $get('anticheat.checks.fly.max-air-seconds', 3)));
        $form->addToggle($msg->text($player, 'cfg.check-reach'), (bool) $get('anticheat.checks.reach.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.reach-max'), 2, 10, 1, (int) round((float) $get('anticheat.checks.reach.max-distance', 4.2)));
        $form->addToggle($msg->text($player, 'cfg.check-killaura'), (bool) $get('anticheat.checks.killaura.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.killaura-hits'), 2, 30, 1, (int) round((float) $get('anticheat.checks.killaura.max-hits-per-second', 8)));
        $form->addSlider($msg->text($player, 'cfg.killaura-angle'), 45, 180, 5, (int) round((float) $get('anticheat.checks.killaura.max-angle', 120)));
        $form->addToggle($msg->text($player, 'cfg.check-nuker'), (bool) $get('anticheat.checks.nuker.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.nuker-max'), 2, 30, 1, (int) round((float) $get('anticheat.checks.nuker.max-blocks-per-second', 8)));
        $form->addToggle($msg->text($player, 'cfg.check-scaffolding'), (bool) $get('anticheat.checks.scaffolding.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.scaffolding-max'), 2, 30, 1, (int) round((float) $get('anticheat.checks.scaffolding.max-blocks-per-second', 7)));
        $form->addToggle($msg->text($player, 'cfg.check-fastbreak'), (bool) $get('anticheat.checks.fastbreak.enabled', true));
        $form->addSlider($msg->text($player, 'cfg.fastbreak-min'), 0, 500, 5, (int) round((float) $get('anticheat.checks.fastbreak.min-break-millis', 25)));
        $player->sendForm($form);
    }
}
