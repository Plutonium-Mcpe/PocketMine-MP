<?php

/*
 *
 *      _    _ _
 *     / \  | | |_ __ _ _   _
 *    / _ \ | | __/ _` | | | |
 *   / ___ \| | || (_| | |_| |
 *  /_/   \_\_|\__\__,_|\__, |
 *                       |___/
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Original work by the PocketMine Team.
 * https://www.pocketmine.net/
 *
 * @author Altay Team
 * @link https://github.com/altayofficial
 */

declare(strict_types=1);

namespace pocketmine\data\bedrock\block\upgrade;

use PHPUnit\Framework\TestCase;
use pocketmine\block\RedstoneRepeater;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\data\bedrock\block\BlockStateNames;
use pocketmine\data\bedrock\block\BlockStateStringValues;
use pocketmine\data\bedrock\block\BlockTypeNames;
use pocketmine\data\bedrock\WorldDataVersions;
use pocketmine\math\Facing;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\world\format\io\GlobalBlockStateHandlers;

final class RepeaterLockUpgradeSchemaTest extends TestCase{

	/**
	 * @phpstan-return \Generator<string, array{string, int, bool}, void, void>
	 */
	public static function oldRepeaterProvider() : \Generator{
		foreach([
			"vanilla" => (1 << 24) | (21 << 16) | (60 << 8) | 33,
			"1.26.50" => (1 << 24) | (26 << 16) | (50 << 8),
			"current" => WorldDataVersions::BLOCK_STATES
		] as $name => $version){
			yield "$name unpowered" => [BlockTypeNames::UNPOWERED_REPEATER, $version, false];
			yield "$name powered" => [BlockTypeNames::POWERED_REPEATER, $version, true];
		}
	}

	/**
	 * @dataProvider oldRepeaterProvider
	 */
	public function testRepeaterWithoutLockIsKept(string $id, int $version, bool $powered) : void{
		$block = self::load(new BlockStateData($id, [
			BlockStateNames::MC_CARDINAL_DIRECTION => new StringTag(BlockStateStringValues::MC_CARDINAL_DIRECTION_EAST),
			BlockStateNames::REPEATER_DELAY => new IntTag(2)
		], $version));

		self::assertInstanceOf(RedstoneRepeater::class, $block);
		self::assertSame($powered, $block->isPowered());
		self::assertSame(3, $block->getDelay());
		self::assertSame(Facing::EAST, $block->getFacing());
	}

	public function testExistingLockIsNotOverwritten() : void{
		$upgraded = GlobalBlockStateHandlers::getUpgrader()->getBlockStateUpgrader()->upgrade(new BlockStateData(
			BlockTypeNames::UNPOWERED_REPEATER,
			[BlockStateNames::LOCKED => new ByteTag(1)],
			WorldDataVersions::BLOCK_STATES
		));

		self::assertTrue($upgraded->getState(BlockStateNames::LOCKED)?->equals(new ByteTag(1)));
	}

	private static function load(BlockStateData $data) : \pocketmine\block\Block{
		$upgraded = GlobalBlockStateHandlers::getUpgrader()->getBlockStateUpgrader()->upgrade($data);
		return RuntimeBlockStateRegistry::getInstance()->fromStateId(GlobalBlockStateHandlers::getDeserializer()->deserialize($upgraded));
	}
}
