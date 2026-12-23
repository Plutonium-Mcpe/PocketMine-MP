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

namespace pocketmine;

use PHPUnit\Framework\TestCase;

final class GarbageCollectorManagerTest extends TestCase{

	private const DEFAULT = 100_001;

	/**
	 * A collection that found nothing means the threshold was too low: it climbs.
	 */
	public function testSterileRunRaisesTheThreshold() : void{
		self::assertSame(self::DEFAULT * 2, GarbageCollectorManager::nextThreshold(self::DEFAULT, 0, 0));
	}

	/**
	 * A few thousand cycles out of a hundred thousand roots is still a run spent on live objects. Treating
	 * it as productive kept the threshold on its floor and the server freezing about once a minute.
	 */
	public function testRunWithLittleGarbageRaisesTheThreshold() : void{
		self::assertSame(self::DEFAULT * 2, GarbageCollectorManager::nextThreshold(self::DEFAULT, 3_000, 200));
	}

	public function testProductiveRunLowersTheThresholdGradually() : void{
		self::assertSame(900_000, GarbageCollectorManager::nextThreshold(1_000_000, 400_000, 14));
	}

	public function testRepeatedProductiveRunsStopAtTheFloor() : void{
		$threshold = 1_000_000;
		for($i = 0; $i < 50; $i++){
			$threshold = GarbageCollectorManager::nextThreshold($threshold, $threshold, 20);
		}

		self::assertSame(self::DEFAULT, $threshold);
	}

	public function testThresholdIsCapped() : void{
		self::assertSame(5_000_000, GarbageCollectorManager::nextThreshold(4_000_000, 0, 0));
		self::assertSame(5_000_000, GarbageCollectorManager::nextThreshold(5_000_000, 0, 0));
	}

	/**
	 * Roots left over above the threshold mean the collection could not keep up, so it climbs even
	 * though it collected something.
	 */
	public function testLeftoverRootsRaiseTheThreshold() : void{
		self::assertSame(self::DEFAULT * 2, GarbageCollectorManager::nextThreshold(self::DEFAULT, 50_000, self::DEFAULT));
	}
}
