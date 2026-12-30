<?php

declare(strict_types=1);

namespace MrLemonIR\SecurityUI\anticheat;

use MrLemonIR\SecurityUI\SecurityPlugin;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\math\Vector3;
use pocketmine\player\GameMode;
use pocketmine\player\Player;

final class AntiCheat{
    /** @var array<string, array<string, mixed>> */
    private array $data = [];

    public function __construct(private SecurityPlugin $plugin){}

    private function enabled() : bool{
        return (bool) $this->plugin->getConfig()->getNested('anticheat.enabled', true);
    }

    private function checkEnabled(string $check) : bool{
        return $this->enabled() && (bool) $this->plugin->getConfig()->getNested('anticheat.checks.' . $check . '.enabled', true);
    }

    private function threshold(string $check, string $key, float $default) : float{
        $value = $this->plugin->getConfig()->getNested('anticheat.checks.' . $check . '.' . $key, $default);
        return is_numeric($value) ? (float) $value : $default;
    }

    private function isCheckable(Player $player) : bool{
        $mode = $player->getGamemode();
        return $mode === GameMode::SURVIVAL || $mode === GameMode::ADVENTURE;
    }

    /** @return array<string, mixed> */
    private function &dataOf(Player $player) : array{
        $name = strtolower($player->getName());
        if(!isset($this->data[$name])){
            $now = microtime(true);
            $this->data[$name] = [
                'speedStart' => $now,
                'speedDist' => 0.0,
                'airStart' => null,
                'airY' => 0.0,
                'hitStart' => $now,
                'hits' => 0,
                'lastVictim' => -1,
                'lastHitTime' => 0.0,
                'breakStart' => $now,
                'breaks' => 0,
                'placeStart' => $now,
                'places' => 0,
                'clicks' => [],
            ];
        }
        return $this->data[$name];
    }

    public function clearPlayer(Player $player) : void{
        unset($this->data[strtolower($player->getName())]);
    }

    public function onMove(PlayerMoveEvent $event) : void{
        if(!$this->enabled()){
            return;
        }
        $player = $event->getPlayer();
        if(!$this->isCheckable($player)){
            return;
        }
        $from = $event->getFrom();
        $to = $event->getTo();
        $now = microtime(true);
        $data = &$this->dataOf($player);

        // Speed
        if($this->checkEnabled('speed')){
            $dx = $to->x - $from->x;
            $dz = $to->z - $from->z;
            $data['speedDist'] = (float) $data['speedDist'] + sqrt($dx * $dx + $dz * $dz);
            $elapsed = $now - (float) $data['speedStart'];
            if($elapsed >= 1.0){
                $rate = (float) $data['speedDist'] / $elapsed;
                $max = $this->threshold('speed', 'max-blocks-per-second', 7.5);
                if($player->getEffects()->has(VanillaEffects::SPEED())){
                    $max *= 1.4;
                }
                if($rate > $max && !$player->isFlying() && !$this->isInWater($player)){
                    $this->flag($player, 'speed', sprintf('%.1f blocks/s (max %.1f)', $rate, $max));
                }
                $data['speedDist'] = 0.0;
                $data['speedStart'] = $now;
            }
        }

        // Fly
        if($this->checkEnabled('fly')){
            if(!$player->isOnGround() && !$player->isFlying() && !$this->isInWater($player)
                && !$player->getEffects()->has(VanillaEffects::LEVITATION())
                ){
                if($data['airStart'] === null){
                    $data['airStart'] = $now;
                    $data['airY'] = $to->y;
                }
                $air = $now - (float) $data['airStart'];
                $maxAir = $this->threshold('fly', 'max-air-seconds', 3.0);
                if($air > $maxAir && ($to->y - (float) $data['airY']) > -1.0){
                    $this->flag($player, 'fly', sprintf('Airborne %.1fs without falling', $air));
                    $event->cancel();
                }
            } else {
                $data['airStart'] = null;
                $data['airY'] = $to->y;
            }
        }
    }

    private function isInWater(Player $player) : bool{
        $block = $player->getWorld()->getBlock($player->getPosition());
        return $block instanceof \pocketmine\block\Water;
    }

    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->enabled()){
            return;
        }
        $player = $event->getPlayer();
        if(!$this->isCheckable($player) || $event->getAction() !== PlayerInteractEvent::LEFT_CLICK_BLOCK){
            return;
        }
        $data = &$this->dataOf($player);
        $clicks = $data['clicks'];
        if(!is_array($clicks)){
            $clicks = [];
        }
        $now = microtime(true);
        $pos = $event->getBlock()->getPosition();
        $clicks[$pos->getFloorX() . ':' . $pos->getFloorY() . ':' . $pos->getFloorZ()] = $now;
        if(count($clicks) > 40){
            $clicks = array_slice($clicks, -40, null, true);
        }
        $data['clicks'] = $clicks;
    }

    public function onBreak(BlockBreakEvent $event) : void{
        if(!$this->enabled()){
            return;
        }
        $player = $event->getPlayer();
        if(!$this->isCheckable($player)){
            return;
        }
        $block = $event->getBlock();
        $pos = $block->getPosition();
        $now = microtime(true);
        $data = &$this->dataOf($player);

        // Nuker
        if($this->checkEnabled('nuker')){
            $elapsed = $now - (float) $data['breakStart'];
            if($elapsed >= 1.0){
                $data['breaks'] = 0;
                $data['breakStart'] = $now;
            }
            $data['breaks'] = (int) $data['breaks'] + 1;
            $maxRate = $this->threshold('nuker', 'max-blocks-per-second', 8.0);
            $maxDist = $this->threshold('nuker', 'max-distance', 5.5);
            $dist = $player->getEyePos()->distance($pos->add(0.5, 0.5, 0.5));
            if((int) $data['breaks'] > $maxRate){
                $this->flag($player, 'nuker', 'Broke ' . $data['breaks'] . ' blocks in 1s');
            } elseif($dist > $maxDist){
                $this->flag($player, 'nuker', sprintf('Broke block at %.1f blocks', $dist));
            }
        }

        // Fast break
        if($this->checkEnabled('fastbreak')){
            $key = $pos->getFloorX() . ':' . $pos->getFloorY() . ':' . $pos->getFloorZ();
            $clicks = $data['clicks'];
            $tap = is_array($clicks) && isset($clicks[$key]) && is_numeric($clicks[$key]) ? (float) $clicks[$key] : null;
            if($tap !== null){
                $elapsedMs = ($now - $tap) * 1000.0;
                $hardness = $block->getBreakInfo()->getHardness();
                $minMs = $this->threshold('fastbreak', 'min-break-millis', 25.0);
                if($hardness >= 0.3 && $elapsedMs >= 0.0 && $elapsedMs < $minMs){
                    $this->flag($player, 'fastbreak', sprintf('Broke hardness %.1f block in %.0fms', $hardness, $elapsedMs));
                }
                if(is_array($clicks)){
                    unset($clicks[$key]);
                    $data['clicks'] = $clicks;
                }
            }
        }
    }

    public function onPlace(BlockPlaceEvent $event) : void{
        if(!$this->enabled()){
            return;
        }
        $player = $event->getPlayer();
        if(!$this->isCheckable($player) || !$this->checkEnabled('scaffolding')){
            return;
        }
        $data = &$this->dataOf($player);
        $now = microtime(true);
        $elapsed = $now - (float) $data['placeStart'];
        if($elapsed >= 1.0){
            $data['places'] = 0;
            $data['placeStart'] = $now;
        }
        $data['places'] = (int) $data['places'] + 1;
        $maxRate = $this->threshold('scaffolding', 'max-blocks-per-second', 7.0);
        $maxDist = $this->threshold('scaffolding', 'max-distance', 5.5);

        foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
            $pos = new Vector3((int) $x + 0.5, (int) $y + 0.5, (int) $z + 0.5);
            $dist = $player->getEyePos()->distance($pos);
            if((int) $data['places'] > $maxRate){
                $this->flag($player, 'scaffolding', 'Placed ' . $data['places'] . ' blocks in 1s');
            } elseif($dist > $maxDist){
                $this->flag($player, 'scaffolding', sprintf('Placed block at %.1f blocks', $dist));
            }
        }
    }

    public function onAttack(EntityDamageByEntityEvent $event) : void{
        if(!$this->enabled()){
            return;
        }
        $damager = $event->getDamager();
        if(!$damager instanceof Player || !$this->isCheckable($damager)){
            return;
        }
        $victim = $event->getEntity();
        $eye = $damager->getEyePos();
        $victimPos = $victim->getPosition()->add(0.0, $victim->getEyeHeight() * 0.5, 0.0);
        $dx = $victimPos->getX() - $eye->getX();
        $dy = $victimPos->getY() - $eye->getY();
        $dz = $victimPos->getZ() - $eye->getZ();
        $distance = sqrt($dx * $dx + $dy * $dy + $dz * $dz);

        // Reach
        if($this->checkEnabled('reach')){
            $maxDist = $this->threshold('reach', 'max-distance', 4.2);
            if($distance > $maxDist){
                $this->flag($damager, 'reach', sprintf('Hit at %.2f blocks (max %.2f)', $distance, $maxDist));
            }
        }

        // Killaura
        if($this->checkEnabled('killaura')){
            $data = &$this->dataOf($damager);
            $now = microtime(true);
            if($now - (float) $data['hitStart'] >= 1.0){
                $data['hitStart'] = $now;
                $data['hits'] = 0;
            }
            $data['hits'] = (int) $data['hits'] + 1;
            $maxHits = $this->threshold('killaura', 'max-hits-per-second', 8.0);
            if($data['hits'] > $maxHits){
                $this->flag($damager, 'killaura', 'Hit ' . $data['hits'] . ' times in 1s');
            } elseif((int) $data['lastVictim'] !== $victim->getId() && ($now - (float) $data['lastHitTime']) < 0.15){
                $this->flag($damager, 'killaura', 'Multi-target hit');
            }
            $data['lastVictim'] = $victim->getId();
            $data['lastHitTime'] = $now;

            $dir = $damager->getDirectionVector();
            $length = sqrt($dx * $dx + $dy * $dy + $dz * $dz);
            $dirLength = sqrt($dir->x * $dir->x + $dir->y * $dir->y + $dir->z * $dir->z);
            if($length > 0.001 && $dirLength > 0.001){
                $cos = ($dx * $dir->x + $dy * $dir->y + $dz * $dir->z) / ($length * $dirLength);
                $cos = max(-1.0, min(1.0, $cos));
                $angle = rad2deg(acos($cos));
                $maxAngle = $this->threshold('killaura', 'max-angle', 120.0);
                if($angle > $maxAngle){
                    $this->flag($damager, 'killaura', sprintf('Hit at %.0f degrees', $angle));
                }
            }
        }
    }

    public function flag(Player $player, string $check, string $detail) : void{
        if(!$this->enabled()){
            return;
        }
        $manager = $this->plugin->getSecurityManager();
        $name = strtolower($player->getName());
        $violations = $manager->getViolations($name);
        $decay = max(1, (int) $this->plugin->getConfig()->getNested('anticheat.violation-decay-seconds', 30));
        $now = time();
        $entry = $violations[$check] ?? null;
        if(!is_array($entry) || ($now - (int) ($entry['last'] ?? 0)) > $decay){
            $entry = ['count' => 0, 'last' => $now];
        }
        $entry['count'] = (int) ($entry['count'] ?? 0) + 1;
        $entry['last'] = $now;
        $violations[$check] = $entry;
        $manager->setViolations($name, $violations);
        $manager->alertStaff($player->getName(), $check, $detail);
        $msg = $this->plugin->getMsg();
        $msg->send($player, 'ac.warning', ['check' => $check]);

        $maxForCheck = max(1, (int) $this->threshold($check, 'max-violations', 6.0));
        $kickAfter = max(1, (int) $this->plugin->getConfig()->getNested('anticheat.kick-after', 12));
        $total = 0;
        foreach($violations as $item){
            if(is_array($item)){
                $total += (int) ($item['count'] ?? 0);
            }
        }
        if((int) $entry['count'] >= $maxForCheck || $total >= $kickAfter){
            $player->kick($msg->text($player, 'ac.kicked', ['check' => $check]));
        }
    }
}
