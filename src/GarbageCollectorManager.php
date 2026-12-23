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

use pocketmine\timings\TimingsHandler;
use function gc_collect_cycles;
use function gc_disable;
use function gc_status;
use function hrtime;
use function max;
use function min;
use function number_format;
use function sprintf;

/**
 * Allows threads to manually trigger the cyclic garbage collector using a threshold like PHP's own garbage collector,
 * but triggered at a time that suits the thread instead of in random code pathways.
 *
 * The GC trigger behaviour in this class was adapted from Zend/zend_gc.c as of PHP 8.3.14.
 */
final class GarbageCollectorManager{
	//These values mirror PHP's own GC, which is tuned for short-lived requests where the live object
	//graph is small. A server keeps worlds, chunks, entities and players alive for hours, and walking
	//that graph is what a collection actually costs: production measurements over 37 consecutive runs
	//give 155 ms on average with almost no correlation to the number of roots (R² = 0.23 against root
	//count, and runs that collected nothing still cost 83 ms). The cost is therefore per RUN, not per
	//root, so the only thing that reduces it is running less often.
	//
	//PHP's step of 10,000 cannot get there: the buffer refills 45,000 roots in 200 ms, so the
	//threshold is overtaken as fast as it grows and collection settles into a run every few hundred
	//milliseconds — 150 ms of frozen main thread each time, which players feel as a stutter while the
	//TPS average hides it.
	//
	//The buffer does not hold garbage: any container whose refcount drops without reaching zero is
	//listed, once, until the next run. It therefore levels off at the number of live containers, and
	//below that level a run mostly re-examines live objects. In production 0.2 to 0.35% of the roots
	//examined were garbage, yet a fixed bar of 100 cycles called those runs productive and kept the
	//threshold on its floor. A run is only worth repeating if garbage made up a real share of the
	//buffer; otherwise the threshold doubles until it clears the live set.
	//
	//Cycles left behind in the meantime are collected by the periodic run of the MemoryManager. The
	//maximum bounds what can pile up if that run is disabled.
	private const GC_PRODUCTIVE_SHARE = 0.1;
	private const GC_THRESHOLD_MAX = 5_000_000;
	private const GC_THRESHOLD_DEFAULT = 100_001;
	private const GC_THRESHOLD_CLIMB_FACTOR = 2;
	private const GC_THRESHOLD_FALL_FACTOR = 0.9;

	private int $threshold = self::GC_THRESHOLD_DEFAULT;
	private int $collectionTimeTotalNs = 0;
	private int $runs = 0;

	private \Logger $logger;
	private TimingsHandler $timings;

	public function __construct(
		\Logger $logger,
		?TimingsHandler $parentTimings,
	){
		gc_disable();
		$this->logger = new \PrefixedLogger($logger, "Cyclic Garbage Collector");
		$this->timings = new TimingsHandler("Cyclic Garbage Collector", $parentTimings);
	}

	/**
	 * Threshold a collection leaves behind, given what it found.
	 */
	public static function nextThreshold(int $threshold, int $cyclesCollected, int $rootsAfterGC) : int{
		if($cyclesCollected < $threshold * self::GC_PRODUCTIVE_SHARE || $rootsAfterGC >= $threshold){
			return min(self::GC_THRESHOLD_MAX, $threshold * self::GC_THRESHOLD_CLIMB_FACTOR);
		}

		return max(self::GC_THRESHOLD_DEFAULT, (int) ($threshold * self::GC_THRESHOLD_FALL_FACTOR));
	}

	public function getThreshold() : int{ return $this->threshold; }

	public function getCollectionTimeTotalNs() : int{ return $this->collectionTimeTotalNs; }

	public function maybeCollectCycles() : int{
		$rootsBefore = gc_status()["roots"];
		if($rootsBefore < $this->threshold){
			return 0;
		}

		$this->timings->startTiming();

		$start = hrtime(true);
		$cycles = gc_collect_cycles();
		$end = hrtime(true);

		$rootsAfter = gc_status()["roots"];
		$this->threshold = self::nextThreshold($this->threshold, $cycles, $rootsAfter);

		$this->timings->stopTiming();

		$time = $end - $start;
		$this->collectionTimeTotalNs += $time;
		$this->runs++;
		$this->logger->info(sprintf(
			"Run #%d took %s ms (%s -> %s roots, %s cycles collected) - cumulative GC time: %s ms",
			$this->runs,
			number_format($time / 1_000_000, 2),
			$rootsBefore,
			$rootsAfter,
			$cycles,
			number_format($this->collectionTimeTotalNs / 1_000_000, 2)
		));

		return $cycles;
	}
}
