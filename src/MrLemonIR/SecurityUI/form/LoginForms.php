<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\form;

use jojoe77777\FormAPI\CustomForm;
use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\player\Player;

final class LoginForms{
    public function __construct(private SecurityPlugin $plugin){}

    public function openLoginFlow(Player $player) : void{
        if(!$this->plugin->getLoginManager()->isLoginEnabled()){
            return;
        }
        if(!$this->plugin->getSecurityManager()->hasPassword($player->getName())){
            $this->openRegister($player);
        } else {
            $this->openLogin($player);
        }
    }

    public function openRegister(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $form = new CustomForm(function(Player $player, mixed $data) : void{
            if(!is_array($data)){
                return;
            }
            $this->plugin->getLoginManager()->registerPassword(
                $player,
                (string) ($data[0] ?? ''),
                (string) ($data[1] ?? '')
            );
        });
        $form->setTitle($msg->text($player, 'login.register-title'));
        $form->addInput($msg->text($player, 'login.form-label'), '******');
        $form->addInput($msg->text($player, 'login.confirm-label'), '******');
        $player->sendForm($form);
    }

    public function openLogin(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $form = new CustomForm(function(Player $player, mixed $data) : void{
            if(!is_array($data)){
                return;
            }
            $this->plugin->getLoginManager()->verifyPassword($player, (string) ($data[0] ?? ''));
        });
        $form->setTitle($msg->text($player, 'login.form-title'));
        $form->addInput($msg->text($player, 'login.form-label'), '******');
        $player->sendForm($form);
    }

    public function openTotpSetup(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $secret = $this->plugin->getLoginManager()->ensurePendingSecret($player);
        $form = new CustomForm(function(Player $player, mixed $data) : void{
            if(!is_array($data)){
                return;
            }
            $this->plugin->getLoginManager()->verifyTotpSetup($player, (string) ($data[1] ?? ''));
        });
        $form->setTitle($msg->text($player, 'login.totp-setup-title'));
        $form->addLabel($msg->text($player, 'login.totp-setup-label', ['secret' => $secret]));
        $form->addInput($msg->text($player, 'login.totp-label'), '123456');
        $player->sendForm($form);
    }

    public function openTotpVerify(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $form = new CustomForm(function(Player $player, mixed $data) : void{
            if(!is_array($data)){
                return;
            }
            $this->plugin->getLoginManager()->verifyTotp($player, (string) ($data[0] ?? ''));
        });
        $form->setTitle($msg->text($player, 'login.totp-verify-title'));
        $form->addInput($msg->text($player, 'login.totp-label'), '123456');
        $player->sendForm($form);
    }
}
