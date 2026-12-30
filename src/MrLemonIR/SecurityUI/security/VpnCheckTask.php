<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\security;

use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\scheduler\AsyncTask;

final class VpnCheckTask extends AsyncTask{
    private const TLS_KEY = 'security_plugin';

    public function __construct(
        SecurityPlugin $plugin,
        private string $apiUrl,
        private string $ip,
        private string $playerName
    ){
        $this->storeLocal(self::TLS_KEY, $plugin);
    }

    public function onRun() : void{
        $url = str_replace('{ip}', urlencode($this->ip), $this->apiUrl);
        $result = ['blocked' => false, 'error' => false];
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 4,
                'ignore_errors' => true,
                'header' => "User-Agent: SecurityUI\r\nAccept: application/json\r\n",
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if($body === false){
            $result['error'] = true;
            $this->setResult($result);
            return;
        }
        $json = json_decode($body, true);
        if(!is_array($json)){
            $result['error'] = true;
            $this->setResult($result);
            return;
        }
        $proxy = $json['proxy'] ?? $json['vpn'] ?? $json['blocked'] ?? false;
        $result['blocked'] = (bool) $proxy;
        $this->setResult($result);
    }

    public function onCompletion() : void{
        $plugin = $this->fetchLocal(self::TLS_KEY);
        if(!$plugin instanceof SecurityPlugin){
            return;
        }
        $result = $this->getResult();
        if(!is_array($result)){
            $result = ['blocked' => false, 'error' => true];
        }
        $plugin->getLoginManager()->handleVpnResult(
            $this->playerName,
            (bool) ($result['blocked'] ?? false),
            (bool) ($result['error'] ?? false)
        );
    }
}
