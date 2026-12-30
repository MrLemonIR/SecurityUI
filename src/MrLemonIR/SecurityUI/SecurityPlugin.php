<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI;

use MrLemonIR\SecurityUI\anticheat\AntiCheat;
use MrLemonIR\SecurityUI\chat\ChatFilter;
use MrLemonIR\SecurityUI\command\SecurityCommand;
use MrLemonIR\SecurityUI\form\AdminForms;
use MrLemonIR\SecurityUI\form\LoginForms;
use MrLemonIR\SecurityUI\listener\SecurityListener;
use MrLemonIR\SecurityUI\security\LoginManager;
use MrLemonIR\SecurityUI\security\SecurityManager;
use MrLemonIR\SecurityUI\util\Msg;
use pocketmine\command\PluginCommand;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;

final class SecurityPlugin extends PluginBase{
    private Msg $msg;
    private SecurityManager $securityManager;
    private LoginManager $loginManager;
    private AntiCheat $antiCheat;
    private ChatFilter $chatFilter;
    private LoginForms $loginForms;
    private AdminForms $adminForms;

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        foreach(['data.yml', 'messages_en.yml', 'messages_fa.yml'] as $resource){
            if(!is_file($this->getDataFolder() . $resource)){
                $this->saveResource($resource);
            }
        }

        $this->msg = new Msg($this);
        $this->securityManager = new SecurityManager($this);
        $this->loginManager = new LoginManager($this);
        $this->antiCheat = new AntiCheat($this);
        $this->chatFilter = new ChatFilter($this);
        $this->loginForms = new LoginForms($this);
        $this->adminForms = new AdminForms($this);

        $this->getServer()->getPluginManager()->registerEvents(new SecurityListener($this), $this);
        $command = $this->getCommand('security');
        if($command instanceof PluginCommand){
            $command->setExecutor(new SecurityCommand($this));
        }

        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $this->loginManager->tick();
        }), 20);

        $this->getLogger()->info("SecurityUI enabled.");
    }

    protected function onDisable() : void{
        if(isset($this->securityManager)){
            $this->securityManager->save();
        }
    }

    public function reloadAll() : void{
        $this->reloadConfig();
        $this->msg->reload();
        $this->securityManager->reload();
    }

    public function getMsg() : Msg{
        return $this->msg;
    }

    public function getSecurityManager() : SecurityManager{
        return $this->securityManager;
    }

    public function getLoginManager() : LoginManager{
        return $this->loginManager;
    }

    public function getAntiCheat() : AntiCheat{
        return $this->antiCheat;
    }

    public function getChatFilter() : ChatFilter{
        return $this->chatFilter;
    }

    public function getLoginForms() : LoginForms{
        return $this->loginForms;
    }

    public function getAdminForms() : AdminForms{
        return $this->adminForms;
    }
}
