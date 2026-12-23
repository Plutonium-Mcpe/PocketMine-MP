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

use pocketmine\data\bedrock\block\BlockStateNames;
use pocketmine\data\bedrock\block\BlockTypeNames;
use pocketmine\nbt\tag\ByteTag;

/**
 * Bedrock 1.26.70 added the "locked" property to repeaters without bumping the blockstate version.
 *
 * The upstream schema for this change has the version vanilla writes (1.21.60.33), which is lower than the version we
 * write, so it's never applied to our own worlds. This one shares the version of {@link NeighbourConnectionUpgradeSchema}
 * so that both are applied to blockstates which already have the current version.
 */
final class RepeaterLockUpgradeSchema{

	public const SCHEMA_ID = 10002;

	private function __construct(){
	}

	public static function create() : BlockStateUpgradeSchema{
		$schema = new BlockStateUpgradeSchema(1, 26, 60, 0, self::SCHEMA_ID);

		foreach([BlockTypeNames::POWERED_REPEATER, BlockTypeNames::UNPOWERED_REPEATER] as $id){
			$schema->addedProperties[$id][BlockStateNames::LOCKED] = new ByteTag(0);
		}

		return $schema;
	}
}
