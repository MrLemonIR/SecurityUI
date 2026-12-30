<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\security;

use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;

final class LoginManager{
    /**
     * @var array<string, array{authenticated: bool, joined: int, attempts: int, vpnPending: bool}>
     */
    private array $sessions = [];
    /** @var array<string, string> */
    private array $pendingSecrets = [];

    public function __construct(private SecurityPlugin $plugin){}

    public function isLoginEnabled() : bool{
        return (bool) $this->plugin->getConfig()->getNested('login.enabled', true);
    }

    public function isAuthenticated(Player $player) : bool{
        if(!$this->isLoginEnabled()){
            return true;
        }
        $session = $this->sessions[strtolower($player->getName())] ?? null;
        return $session !== null && $session['authenticated'];
    }

    public function onJoin(Player $player) : void{
        $name = strtolower($player->getName());
        $manager = $this->plugin->getSecurityManager();
        $msg = $this->plugin->getMsg();
        $ip = $player->getNetworkSession()->getIp();

        if($manager->isBannedName($player->getName())){
            $player->kick($msg->text($player, 'login.kicked-banned'));
            return;
        }
        if($manager->isBannedIp($ip)){
            $player->kick($msg->text($player, 'login.kicked-ip'));
            return;
        }
        if($manager->isWhitelistEnabled() && !$manager->isWhitelisted($player->getName()) && !$player->hasPermission('security.admin')){
            $player->kick($msg->text($player, 'login.kicked-whitelist'));
            return;
        }

        $this->sessions[$name] = [
            'authenticated' => !$this->isLoginEnabled(),
            'joined' => time(),
            'attempts' => 0,
            'vpnPending' => false,
        ];
        if(!$this->isLoginEnabled()){
            return;
        }

        $vpnUrl = $this->plugin->getConfig()->getNested('login.vpn-check.api-url', '');
        if((bool) $this->plugin->getConfig()->getNested('login.vpn-check.enabled', false) && is_string($vpnUrl) && $vpnUrl !== '' && !$player->hasPermission('security.admin')){
            $this->sessions[$name]['vpnPending'] = true;
            $msg->send($player, 'login.vpn-checking');
            $task = new VpnCheckTask($this->plugin, $vpnUrl, $ip, $player->getName());
            $this->plugin->getServer()->getAsyncPool()->submitTask($task);
            return;
        }
        $this->scheduleLoginForm($player, 20);
    }

    private function scheduleLoginForm(Player $player, int $delayTicks) : void{
        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player) : void{
            if(!$player->isClosed() && $this->isLoginEnabled() && !$this->isAuthenticated($player)){
                $this->plugin->getLoginForms()->openLoginFlow($player);
            }
        }), $delayTicks);
    }

    public function handleVpnResult(string $playerName, bool $blocked, bool $error) : void{
        $name = strtolower($playerName);
        $player = $this->plugin->getServer()->getPlayerExact($playerName);
        if($player === null){
            unset($this->sessions[$name]);
            return;
        }
        if(!isset($this->sessions[$name])){
            return;
        }
        $this->sessions[$name]['vpnPending'] = false;
        $blockOnError = (bool) $this->plugin->getConfig()->getNested('login.vpn-check.block-on-error', false);
        if($blocked || ($error && $blockOnError)){
            $this->plugin->getSecurityManager()->alertStaff($player->getName(), 'vpn', $blocked ? 'VPN/proxy detected' : 'VPN check failed');
            $player->kick($this->plugin->getMsg()->text($player, 'login.kicked-vpn'));
            return;
        }
        $this->scheduleLoginForm($player, 10);
    }

    public function onQuit(Player $player) : void{
        $name = strtolower($player->getName());
        unset($this->sessions[$name], $this->pendingSecrets[$name]);
    }

    public function tick() : void{
        if(!$this->isLoginEnabled()){
            return;
        }
        $timeout = max(10, (int) $this->plugin->getConfig()->getNested('login.timeout', 60));
        $now = time();
        foreach($this->sessions as $name => $session){
            if($session['authenticated']){
                continue;
            }
            if($session['vpnPending']){
                continue;
            }
            if($now - $session['joined'] > $timeout){
                $player = $this->plugin->getServer()->getPlayerExact($name);
                if($player !== null){
                    $player->kick($this->plugin->getMsg()->text($player, 'login.kicked-timeout'));
                }
                unset($this->sessions[$name]);
            }
        }
    }

    public function registerPassword(Player $player, string $password, string $confirm) : void{
        $msg = $this->plugin->getMsg();
        $min = max(4, (int) $this->plugin->getConfig()->getNested('login.password-min-length', 4));
        if(strlen($password) < $min){
            $msg->send($player, 'login.password-short', ['min' => $min]);
            $this->plugin->getLoginForms()->openRegister($player);
            return;
        }
        if($password !== $confirm){
            $msg->send($player, 'login.password-mismatch');
            $this->plugin->getLoginForms()->openRegister($player);
            return;
        }
        $this->plugin->getSecurityManager()->setPassword($player->getName(), $password);
        $msg->send($player, 'login.registered');
        $this->continueAfterPassword($player);
    }

    public function verifyPassword(Player $player, string $password) : void{
        $msg = $this->plugin->getMsg();
        $name = strtolower($player->getName());
        $manager = $this->plugin->getSecurityManager();
        if(!$manager->hasPassword($player->getName())){
            $this->plugin->getLoginForms()->openRegister($player);
            return;
        }
        if($manager->checkPassword($player->getName(), $password)){
            if(isset($this->sessions[$name])){
                $this->sessions[$name]['attempts'] = 0;
            }
            $this->continueAfterPassword($player);
            return;
        }
        $this->failedAttempt($player);
    }

    private function continueAfterPassword(Player $player) : void{
        if($this->requiresStaffTotp($player)){
            $manager = $this->plugin->getSecurityManager();
            if($manager->getTotpSecret($player->getName()) === null){
                $this->ensurePendingSecret($player);
                $this->plugin->getLoginForms()->openTotpSetup($player);
            } else {
                $this->plugin->getLoginForms()->openTotpVerify($player);
            }
            return;
        }
        $this->completeLogin($player);
    }

    private function requiresStaffTotp(Player $player) : bool{
        return $player->hasPermission('security.staff') && (bool) $this->plugin->getConfig()->getNested('login.staff-2fa', true);
    }

    public function ensurePendingSecret(Player $player) : string{
        $name = strtolower($player->getName());
        if(!isset($this->pendingSecrets[$name])){
            $this->pendingSecrets[$name] = Totp::generateSecret();
        }
        return $this->pendingSecrets[$name];
    }

    public function getPendingSecret(Player $player) : ?string{
        return $this->pendingSecrets[strtolower($player->getName())] ?? null;
    }

    public function verifyTotpSetup(Player $player, string $code) : void{
        $msg = $this->plugin->getMsg();
        $name = strtolower($player->getName());
        $secret = $this->pendingSecrets[$name] ?? null;
        if($secret === null){
            $this->plugin->getLoginForms()->openLoginFlow($player);
            return;
        }
        if(Totp::verify($secret, $code)){
            $this->plugin->getSecurityManager()->setTotpSecret($player->getName(), $secret);
            unset($this->pendingSecrets[$name]);
            $msg->send($player, 'login.totp-enabled');
            $this->completeLogin($player);
            return;
        }
        $msg->send($player, 'login.totp-wrong');
        $this->plugin->getLoginForms()->openTotpSetup($player);
    }

    public function verifyTotp(Player $player, string $code) : void{
        $msg = $this->plugin->getMsg();
        $secret = $this->plugin->getSecurityManager()->getTotpSecret($player->getName());
        if($secret === null){
            $this->ensurePendingSecret($player);
            $this->plugin->getLoginForms()->openTotpSetup($player);
            return;
        }
        if(Totp::verify($secret, $code)){
            $this->completeLogin($player);
            return;
        }
        $this->failedAttempt($player);
    }

    private function failedAttempt(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $name = strtolower($player->getName());
        $maxAttempts = max(1, (int) $this->plugin->getConfig()->getNested('login.max-attempts', 3));
        if(!isset($this->sessions[$name])){
            $this->sessions[$name] = ['authenticated' => false, 'joined' => time(), 'attempts' => 0, 'vpnPending' => false];
        }
        $this->sessions[$name]['attempts']++;
        $attempts = $this->sessions[$name]['attempts'];
        if($attempts >= $maxAttempts){
            $player->kick($msg->text($player, 'login.kicked-attempts'));
            unset($this->sessions[$name]);
            return;
        }
        $msg->send($player, 'login.wrong-password', ['left' => $maxAttempts - $attempts]);
        $this->plugin->getLoginForms()->openLoginFlow($player);
    }

    public function completeLogin(Player $player) : void{
        $name = strtolower($player->getName());
        if(!isset($this->sessions[$name])){
            $this->sessions[$name] = ['authenticated' => true, 'joined' => time(), 'attempts' => 0, 'vpnPending' => false];
        }
        $this->sessions[$name]['authenticated'] = true;
        unset($this->pendingSecrets[$name]);
        $msg = $this->plugin->getMsg();
        $msg->send($player, 'login.success');
        $player->sendTitle($msg->text($player, 'login.success-title'), $msg->text($player, 'login.success-sub'));
    }
}
