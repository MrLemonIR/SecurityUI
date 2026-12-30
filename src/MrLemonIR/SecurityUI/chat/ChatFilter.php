<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\chat;

use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\server\CommandEvent;
use pocketmine\player\Player;

final class ChatFilter{
    /** @var array<string, float[]> */
    private array $messageTimes = [];
    /** @var array<string, float[]> */
    private array $commandTimes = [];

    public function __construct(private SecurityPlugin $plugin){}

    private function windowCount(array &$times, string $name, float $now, float $window) : int{
        $list = $times[$name] ?? [];
        $list = array_values(array_filter($list, static fn(float $t) => $now - $t <= $window));
        $list[] = $now;
        $times[$name] = $list;
        return count($list);
    }

    public function onChat(PlayerChatEvent $event) : void{
        $player = $event->getPlayer();
        $msg = $this->plugin->getMsg();
        if(!$this->plugin->getLoginManager()->isAuthenticated($player)){
            $event->cancel();
            $msg->send($player, 'login.must-login');
            return;
        }
        $manager = $this->plugin->getSecurityManager();
        if($manager->isMuted($player->getName())){
            $event->cancel();
            $msg->send($player, 'chat.muted', ['seconds' => $manager->getMuteRemaining($player->getName())]);
            return;
        }
        $name = strtolower($player->getName());
        $now = microtime(true);
        $message = $event->getMessage();

        // Anti-spam
        if((bool) $this->plugin->getConfig()->getNested('chat.anti-spam.enabled', true)){
            $window = max(1, (int) $this->plugin->getConfig()->getNested('chat.anti-spam.window-seconds', 5));
            $max = max(1, (int) $this->plugin->getConfig()->getNested('chat.anti-spam.max-messages', 3));
            $count = $this->windowCount($this->messageTimes, $name, $now, (float) $window);
            if($count > $max){
                $muteSeconds = max(1, (int) $this->plugin->getConfig()->getNested('chat.anti-spam.mute-seconds', 30));
                $manager->mute($player->getName(), $muteSeconds);
                $manager->alertStaff($player->getName(), 'chat-spam', 'Auto mute for ' . $muteSeconds . 's');
                $event->cancel();
                $msg->send($player, 'chat.spam-muted', ['seconds' => $muteSeconds]);
                return;
            }
        }

        // XSS filter
        if((bool) $this->plugin->getConfig()->getNested('chat.xss-filter', true)){
            $clean = preg_replace('/<[^>]*>/', '', $message) ?? $message;
            $clean = str_replace(['<', '>'], '', $clean);
            $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $clean) ?? $clean;
            if($clean !== $message){
                $event->setMessage($clean);
                $message = $clean;
                $msg->send($player, 'chat.xss-filtered');
            }
        }

        // Blacklist
        $blacklist = $this->plugin->getConfig()->getNested('chat.blacklist', []);
        if(is_array($blacklist)){
            foreach($blacklist as $word){
                if(!is_string($word) || trim($word) === ''){
                    continue;
                }
                if(mb_stripos($message, $word) !== false){
                    $event->cancel();
                    $msg->send($player, 'chat.blacklisted');
                    $manager->addAlert($player->getName(), 'chat-filter', 'Blacklisted word');
                    return;
                }
            }
        }

        // Link filter
        if((bool) $this->plugin->getConfig()->getNested('chat.link-filter', true)){
            if(!$this->isLinkAllowed($message)){
                $event->cancel();
                $msg->send($player, 'chat.link-blocked');
                $manager->addAlert($player->getName(), 'chat-filter', 'Blocked link');
                return;
            }
        }
    }

    private function containsLink(string $message) : bool{
        if(preg_match('/(https?:\/\/|www\.)\S+/i', $message) === 1){
            return true;
        }
        return preg_match('/\b[a-z0-9-]+\.(com|net|org|ir|xyz|ru|io|me|gg|tk|ml|info|co|app|site|online)\b/i', $message) === 1;
    }

    private function isLinkAllowed(string $message) : bool{
        if(!$this->containsLink($message)){
            return true;
        }
        $allowed = $this->plugin->getConfig()->getNested('chat.allowed-links', []);
        if(!is_array($allowed) || count($allowed) === 0){
            return false;
        }
        foreach($allowed as $domain){
            if(is_string($domain) && trim($domain) !== '' && stripos($message, trim($domain)) !== false){
                return true;
            }
        }
        return false;
    }

    public function onCommand(CommandEvent $event) : void{
        $sender = $event->getSender();
        if(!$sender instanceof Player){
            return;
        }
        $player = $sender;
        $msg = $this->plugin->getMsg();
        if(!$this->plugin->getLoginManager()->isAuthenticated($player)){
            $event->cancel();
            $msg->send($player, 'login.must-login');
            return;
        }
        if(!(bool) $this->plugin->getConfig()->getNested('chat.command-flood.enabled', true)){
            return;
        }
        $name = strtolower($player->getName());
        $now = microtime(true);
        $window = max(1, (int) $this->plugin->getConfig()->getNested('chat.command-flood.window-seconds', 3));
        $max = max(1, (int) $this->plugin->getConfig()->getNested('chat.command-flood.max-commands', 4));
        $count = $this->windowCount($this->commandTimes, $name, $now, (float) $window);
        if($count > $max){
            $muteSeconds = max(1, (int) $this->plugin->getConfig()->getNested('chat.command-flood.mute-seconds', 15));
            $manager = $this->plugin->getSecurityManager();
            $manager->mute($player->getName(), $muteSeconds);
            $manager->addAlert($player->getName(), 'command-flood', 'Auto mute for ' . $muteSeconds . 's');
            $event->cancel();
            $msg->send($player, 'chat.command-flood-muted', ['seconds' => $muteSeconds]);
        }
    }

    public function clearPlayer(Player $player) : void{
        $name = strtolower($player->getName());
        unset($this->messageTimes[$name], $this->commandTimes[$name]);
    }
}
