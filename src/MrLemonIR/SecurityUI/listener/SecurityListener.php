<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\listener;

use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\server\CommandEvent;
use pocketmine\player\Player;

final class SecurityListener implements Listener{
    public function __construct(private SecurityPlugin $plugin){}

    private function requireLogin(Player $player) : bool{
        return $this->plugin->getLoginManager()->isAuthenticated($player);
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        $this->plugin->getLoginManager()->onJoin($event->getPlayer());
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        $player = $event->getPlayer();
        $this->plugin->getLoginManager()->onQuit($player);
        $this->plugin->getAntiCheat()->clearPlayer($player);
        $this->plugin->getChatFilter()->clearPlayer($player);
        $this->plugin->getMsg()->clearOverride($player);
    }

    public function onMove(PlayerMoveEvent $event) : void{
        $player = $event->getPlayer();
        if(!$this->requireLogin($player)){
            $event->cancel();
            return;
        }
        $this->plugin->getAntiCheat()->onMove($event);
    }

    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->requireLogin($event->getPlayer())){
            $event->cancel();
            $this->plugin->getMsg()->send($event->getPlayer(), 'login.must-login');
            return;
        }
        $this->plugin->getAntiCheat()->onInteract($event);
    }

    public function onItemUse(PlayerItemUseEvent $event) : void{
        if(!$this->requireLogin($event->getPlayer())){
            $event->cancel();
        }
    }

    public function onDrop(PlayerDropItemEvent $event) : void{
        if(!$this->requireLogin($event->getPlayer())){
            $event->cancel();
        }
    }

    public function onDamage(EntityDamageEvent $event) : void{
        $entity = $event->getEntity();
        if($entity instanceof Player && !$this->requireLogin($entity)){
            $event->cancel();
        }
    }

    public function onDamageByEntity(EntityDamageByEntityEvent $event) : void{
        $damager = $event->getDamager();
        if($damager instanceof Player && !$this->requireLogin($damager)){
            $event->cancel();
            return;
        }
        $this->plugin->getAntiCheat()->onAttack($event);
    }

    public function onBreak(BlockBreakEvent $event) : void{
        if(!$this->requireLogin($event->getPlayer())){
            $event->cancel();
            return;
        }
        $this->plugin->getAntiCheat()->onBreak($event);
    }

    public function onPlace(BlockPlaceEvent $event) : void{
        if(!$this->requireLogin($event->getPlayer())){
            $event->cancel();
            return;
        }
        $this->plugin->getAntiCheat()->onPlace($event);
    }

    public function onChat(PlayerChatEvent $event) : void{
        $this->plugin->getChatFilter()->onChat($event);
    }

    public function onCommand(CommandEvent $event) : void{
        $this->plugin->getChatFilter()->onCommand($event);
    }
}
