<?php
/* *********************************************************************
 * This Original Work is copyright of 51 Degrees Mobile Experts Limited.
 * Copyright 2026 51 Degrees Mobile Experts Limited, Davidson House,
 * Forbury Square, Reading, Berkshire, United Kingdom RG1 3EU.
 *
 * This Original Work is licensed under the European Union Public Licence
 * (EUPL) v.1.2 and is subject to its terms as set out below.
 *
 * If a copy of the EUPL was not distributed with this file, You can obtain
 * one at https://opensource.org/licenses/EUPL-1.2.
 *
 * The 'Compatible Licences' set out in the Appendix to the EUPL (as may be
 * amended by the European Commission) shall be deemed incompatible for
 * the purposes of the Work and the provisions of the compatibility
 * clause in Article 5 of the EUPL shall not apply.
 *
 * If using the Work as, or as part of, a network application, by
 * including the attribution notice(s) required under Article 5 of the EUPL
 * in the end user terms of the application under an appropriate heading,
 * such notice(s) shall fulfill the requirements of that article.
 * ********************************************************************* */

declare(strict_types=1);

namespace fiftyone\pipeline\devicedetection;

use fiftyone\pipeline\engines\AspectDataDictionary;

/**
 * One profile the hardware profile lookup gives. It is the Aspect Data the
 * cloud Device Detection engine gives, so a profile is read with get() or
 * as a property, as device results are. It also reads as an array of
 * Property values, by name, in a foreach, with count() and with
 * json_encode(). Setting or removing a value by name changes this profile
 * only, and logs a warning.
 *
 * @implements \ArrayAccess<string, mixed>
 * @implements \IteratorAggregate<string, mixed>
 */
class HardwareProfileData extends AspectDataDictionary implements
    \ArrayAccess,
    \Countable,
    \IteratorAggregate,
    \JsonSerializable
{
    public const CHANGED_MESSAGE = 'A hardware profile was changed. The change is kept on that profile only. Copy its values into an array of your own to change them, for example with iterator_to_array().';

    /**
     * Values set on the profile by name, which take the place of its own.
     *
     * @var array<int|string, mixed>
     */
    private array $set = [];

    /**
     * Names removed from the profile, as keys.
     *
     * @var array<int|string, true>
     */
    private array $removed = [];

    /**
     * The profile's values, with those set and removed by name.
     *
     * @return array<string, mixed>
     */
    public function asDictionary(): array
    {
        return array_diff_key(
            array_replace(parent::asDictionary(), $this->set),
            $this->removed
        );
    }

    /**
     * A value set by name, or else the profile's own value, or null for a
     * name removed.
     *
     * @return mixed
     */
    public function getInternal(string $key)
    {
        if (array_key_exists($key, $this->set)) {
            return $this->set[$key];
        }
        if (array_key_exists($key, $this->removed)) {
            return null;
        }

        return parent::getInternal($key);
    }

    /**
     * @param mixed $offset
     */
    public function offsetExists($offset): bool
    {
        return isset($this->asDictionary()[$offset]);
    }

    /**
     * The Property's value, or null when the profile does not have it.
     *
     * @param mixed $offset
     * @return mixed
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->asDictionary()[$offset] ?? null;
    }

    /**
     * Sets a value on this profile, and logs a warning.
     *
     * @param mixed $offset the name, or null to add the value at the end
     * @param mixed $value
     */
    public function offsetSet($offset, $value): void
    {
        $this->warnChanged();
        if ($offset === null) {
            $this->set[] = $value;
            return;
        }
        unset($this->removed[$offset]);
        $this->set[$offset] = $value;
    }

    /**
     * Removes a value from this profile, and logs a warning.
     *
     * @param mixed $offset
     */
    public function offsetUnset($offset): void
    {
        $this->warnChanged();
        unset($this->set[$offset]);
        $this->removed[$offset] = true;
    }

    /**
     * Logs that a profile was changed, once in the life of each Pipeline
     * the engine is in.
     */
    private function warnChanged(): void
    {
        foreach ($this->flowElement->pipelines as $pipeline) {
            $pipeline->logOnce('warning', self::class, self::CHANGED_MESSAGE);
        }
    }

    public function count(): int
    {
        return count($this->asDictionary());
    }

    /**
     * @return \ArrayIterator<string, mixed>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->asDictionary());
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->asDictionary();
    }
}
