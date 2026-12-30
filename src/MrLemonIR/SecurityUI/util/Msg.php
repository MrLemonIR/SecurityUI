<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\util;

use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\player\Player;
use pocketmine\utils\Config;

final class Msg{
    private const LANGS = ['en', 'fa'];

    /** @var array<string, array<string, string>> */
    private array $messages = [];
    /** @var array<string, string> */
    private array $overrides = [];

    public function __construct(private SecurityPlugin $plugin){
        $this->reload();
    }

    public function reload() : void{
        $this->messages = [];
        foreach(self::LANGS as $lang){
            $file = $this->plugin->getDataFolder() . 'messages_' . $lang . '.yml';
            if(!is_file($file)){
                $this->plugin->saveResource('messages_' . $lang . '.yml');
            }
            $config = new Config($file, Config::YAML, []);
            /** @var array<string, mixed> $all */
            $all = $config->getAll();
            $flat = [];
            foreach($all as $key => $value){
                if(is_string($value) || is_numeric($value)){
                    $flat[(string) $key] = (string) $value;
                }
            }
            $this->messages[$lang] = $flat;
        }
    }

    public function setOverride(Player $player, string $lang) : void{
        if(in_array($lang, self::LANGS, true)){
            $this->overrides[strtolower($player->getName())] = $lang;
        }
    }

    public function clearOverride(Player $player) : void{
        unset($this->overrides[strtolower($player->getName())]);
    }

    public function get(string $key, array $params = [], ?string $lang = null) : string{
        if($lang === null){
            $lang = (string) $this->plugin->getConfig()->get('language', 'en');
        }
        if(!isset($this->messages[$lang])){
            $lang = 'en';
        }
        $message = $this->messages[$lang][$key] ?? $this->messages['en'][$key] ?? $key;
        foreach($params as $name => $value){
            $message = str_replace('{' . $name . '}', (string) $value, $message);
        }
        return $message;
    }

    public function prefix(?string $lang = null) : string{
        return $this->get('general.prefix', [], $lang);
    }

    public function langOf(Player $player) : string{
        $override = $this->overrides[strtolower($player->getName())] ?? null;
        if($override !== null){
            return $override;
        }
        if((bool) $this->plugin->getConfig()->get('auto-language', true)){
            if(str_starts_with(strtolower($player->getLocale()), 'fa')){
                return 'fa';
            }
        }
        $lang = (string) $this->plugin->getConfig()->get('language', 'en');
        return isset($this->messages[$lang]) ? $lang : 'en';
    }

    public function text(Player $player, string $key, array $params = []) : string{
        return $this->get($key, $params, $this->langOf($player));
    }

    public function send(Player $player, string $key, array $params = []) : void{
        $lang = $this->langOf($player);
        $player->sendMessage($this->prefix($lang) . $this->get($key, $params, $lang));
    }

    public function getForLang(string $lang, string $key, array $params = []) : string{
        return $this->prefix($lang) . $this->get($key, $params, $lang);
    }
}
