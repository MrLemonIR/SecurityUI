<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\command;

use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\command\Command;
use pocketmine\command\CommandExecutor;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;

final class SecurityCommand implements CommandExecutor{
    public function __construct(private SecurityPlugin $plugin){}

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(!$command->testPermission($sender)){
            return true;
        }
        if(!$sender instanceof Player){
            $sender->sendMessage($this->plugin->getMsg()->get('general.player-only'));
            return true;
        }
        $msg = $this->plugin->getMsg();
        $sub = strtolower((string) ($args[0] ?? ''));
        if($sub === ''){
            if($sender->hasPermission('security.admin')){
                $this->plugin->getAdminForms()->openPanel($sender);
            } else {
                $this->plugin->getLoginForms()->openLoginFlow($sender);
            }
            return true;
        }
        switch($sub){
            case 'login':
            case 'register':
                $this->plugin->getLoginForms()->openLoginFlow($sender);
                break;
            case 'totp':
            case '2fa':
                $secret = $this->plugin->getSecurityManager()->getTotpSecret($sender->getName());
                if($secret === null){
                    $this->plugin->getLoginManager()->ensurePendingSecret($sender);
                    $this->plugin->getLoginForms()->openTotpSetup($sender);
                } else {
                    $this->plugin->getLoginForms()->openTotpVerify($sender);
                }
                break;
            case 'panel':
            case 'admin':
                if(!$sender->hasPermission('security.admin')){
                    $msg->send($sender, 'general.no-permission');
                    break;
                }
                $this->plugin->getAdminForms()->openPanel($sender);
                break;
            case 'alerts':
                if(!$sender->hasPermission('security.admin')){
                    $msg->send($sender, 'general.no-permission');
                    break;
                }
                $this->plugin->getAdminForms()->openAlerts($sender);
                break;
            case 'reload':
                if(!$sender->hasPermission('security.admin')){
                    $msg->send($sender, 'general.no-permission');
                    break;
                }
                $this->plugin->reloadAll();
                $msg->send($sender, 'general.reloaded');
                break;
            case 'help':
                $msg->send($sender, 'general.help');
                break;
            default:
                $msg->send($sender, 'general.unknown-command');
                break;
        }
        return true;
    }
}
