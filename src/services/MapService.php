<?php
/**
 * Maps for Craft CMS 3
 *
 * @link      https://ethercreative.co.uk
 * @copyright Copyright (c) 2019 Ether Creative
 */

namespace ether\simplemap\services;

use Craft;
use craft\base\Component;
use craft\base\Element;
use craft\base\ElementInterface;
use craft\elements\db\ElementQuery;
use craft\elements\db\ElementQueryInterface;
use craft\errors\InvalidFieldException;
use craft\helpers\Json;
use ether\simplemap\models\Map;
use ether\simplemap\fields\MapField;
use ether\simplemap\records\Map as MapRecord;
use ether\simplemap\SimpleMap;
use Exception;
use function Arrayy\array_first;

/**
 * Class MapService
 *
 * @author  Ether Creative
 * @package ether\simplemap\services
 */
class MapService extends Component
{

	// Properties
	// =========================================================================

	private $_location;
	private $_distance;

	/** @var \WeakMap|null Maps whose missing data has already been looked up */
	private ?\WeakMap $_populated = null;

	// Methods
	// =========================================================================

	/**
	 * @param MapField         $field
	 * @param ElementInterface $owner
	 *
	 * @return bool
	 * @throws InvalidFieldException
	 */
	public function validateField (MapField $field, ElementInterface $owner): bool
	{
		/** @var Map $map */
		$map = $owner->getFieldValue($field->handle);

		$valid = $map->validate();

		foreach ($map->getErrors() as $error)
			$owner->addError($field->handle, $error[0]);

		return $valid;
	}

	/**
	 * @param MapField         $field
	 * @param ElementInterface $owner
	 *
	 * @throws InvalidFieldException
	 */
	public function saveField (MapField $field, ElementInterface $owner)
	{
		/** @var Map $map */
		$map = $owner->getFieldValue($field->handle);

		$map->fieldId     = $field->id;
		$map->ownerId     = $owner->id;
		$map->ownerSiteId = $owner->siteId;

		$record = MapRecord::findOne([
			'ownerId'     => $map->ownerId,
			'ownerSiteId' => $map->ownerSiteId,
			'fieldId'     => $map->fieldId,
		]);

		if ($record)
			$map->id = $record->id;

		$this->saveRecord($map, !$map->id);
	}

	/**
	 * @param Map $map
	 * @param     $isNew
	 *
	 * @throws Exception
	 */
	public function saveRecord (Map $map, $isNew)
	{
		$record = null;

		if (!$isNew)
		{
			$record = MapRecord::findOne($map->id);

			if (!$record)
				throw new Exception('Invalid map ID: ' . $map->id);
		}

		if ($record === null)
		{
			$record = new MapRecord();

			if ($map->id)
				$record->id = $map->id;

			$record->ownerId     = $map->ownerId;
			$record->ownerSiteId = $map->ownerSiteId;
			$record->fieldId     = $map->fieldId;
		}

		$record->lat = $map->lat;
		$record->lng = $map->lng;

		$record->save(false);
	}

	/**
	 * Returns the distance from the search origin (if one exists)
	 *
	 * @param Map $map
	 *
	 * @return float|int|null
	 */
	public function getDistance (Map $map): float|int|null
	{
		if (!$this->_location || !$this->_distance)
			return null;

		$originLat = (float) $this->_location['lat'];
		$originLng = (float) $this->_location['lng'];

		$targetLat = (float) $map->lat;
		$targetLng = (float) $map->lng;

		return (
			$this->_distance *
			rad2deg(
				acos(
					cos(deg2rad($originLat)) *
					cos(deg2rad($targetLat)) *
					cos(deg2rad($originLng) - deg2rad($targetLng)) +
					sin(deg2rad($originLat)) *
					sin(deg2rad($targetLat))
				)
			)
		);
	}

	/**
	 * @param ElementQueryInterface $query
	 * @param mixed                 $value
	 * @param MapField              $field
	 *
	 * @throws Exception
	 */
	public function modifyElementsQuery (ElementQueryInterface $query, mixed $value, MapField $field)
	{
		if (is_null($value))
			return;

		// Work-around for Craft built-in GraphQL not supporting custom
		// arguments for fields:

		// If it's an array with a 0 key, that means it's likely to be a `[QueryArgument]`
		if (is_array($value) && array_key_exists(0, $value))
			$value = $value[0];

		// If it's a string, check to see if it's JSON and decode it.
		if (is_string($value))
			$value = Json::decodeIfJson($value);

		// End work-around

		/** @var ElementQuery $query */

		$table = MapRecord::TableName;
		$alias = MapRecord::TableNameClean . '_' . $field->handle;
		$on = [
			'and',
			'[[elements.id]] = [[' . $alias . '.ownerId]]',
			'[[elements.dateDeleted]] IS NULL',
			'[[elements_sites.siteId]] = [[' . $alias . '.ownerSiteId]]',
			'[[' . $alias . '.fieldId]] = ' . $field->id,
		];

		$query->subQuery->join('LEFT JOIN', $table . ' ' . $alias, $on);

		if ($value === ':empty:')
		{
			$query->subQuery->andWhere([
				'[[' . $alias . '.lat]]' => null,
			]);

			return;
		}
		else if ($value === ':notempty:' || $value === 'not :empty:')
		{
			$query->subQuery->andWhere([
				'not',
				['[[' . $alias . '.lat]]' => null],
			]);

			return;
		}

		$oldOrderBy = null;
		$search = false;

		if (!is_array($query->orderBy))
		{
			$oldOrderBy = $query->orderBy;
			$query->orderBy = [];
		}

		// Coordinate CraftQL support
		if (array_key_exists('coordinate', $value))
			$value['location'] = $value['coordinate'];

		if (array_key_exists('location', $value))
			$search = $this->_searchLocation($query, $value, $alias);

		if (array_key_exists('distance', $query->orderBy))
			$this->_replaceOrderBy($query, $search);

		if (empty($query->orderBy))
			$query->orderBy = $oldOrderBy;
	}

	/**
	 * Populates missing data for every Map field on the element that has
	 * changed, before it's validated (so a required field given only an
	 * address gets its coordinates first)
	 *
	 * @param ElementInterface $element
	 *
	 * @throws Exception
	 */
	public function populateDirtyMaps (ElementInterface $element): void
	{
		$fieldLayout = $element->getFieldLayout();

		if (!$fieldLayout)
			return;

		foreach ($fieldLayout->getCustomFields() as $field)
			if ($field instanceof MapField)
				$this->populateIfDirty($field, $element);
	}

	/**
	 * Populates the field's missing data if its value has changed (or the
	 * element is being resaved)
	 *
	 * @param MapField         $field
	 * @param ElementInterface $element
	 *
	 * @throws Exception
	 */
	public function populateIfDirty (MapField $field, ElementInterface $element): void
	{
		// Revisions and copies propagating to other sites duplicate a value
		// that has already been populated
		if ($element->getIsRevision() || $element->propagating)
			return;

		if (!$element->isFieldDirty($field->handle))
			return;

		$map = $element->getFieldValue($field->handle);

		if ($map instanceof Map)
			$this->populateMissingData($map, $field);
	}

	/**
	 * Populates any missing location data. Each map is only looked up once
	 * per request.
	 *
	 * @param Map      $map
	 * @param MapField $field
	 *
	 * @throws Exception
	 */
	public function populateMissingData (Map $map, MapField $field)
	{
		$settings = SimpleMap::getInstance()->getSettings();

		// Missing zoom
		if (!$map->zoom)
			$map->zoom = $field->zoom;

		// Skip the rest if populate missing is disabled
		if ($settings->disablePopulateMissingFieldData)
			return;

		$this->_populated ??= new \WeakMap();

		if (isset($this->_populated[$map]))
			return;

		$this->_populated[$map] = true;

		$postcode = is_array($map->parts)
			? @$map->parts['postcode']
			: $map->parts->postcode;

		// Missing Lat / Lng
		if (!($map->lat && $map->lng) && !empty($map->address ?: $postcode))
		{
			$latLng = GeoService::latLngFromAddress($map->address ?: $postcode);
			if ($latLng)
			{
				$map->lat = $latLng['lat'];
				$map->lng = $latLng['lng'];
			}
		}

		// Missing address / parts
		if ((!$map->address || $map->address === $postcode) && ($map->lat && $map->lng))
		{
			$loc = GeoService::addressFromLatLng($map->lat, $map->lng);
			if ($loc)
			{
				$map->address = $loc['address'];
				$map->parts   = Map::normalizeParts(array_merge(
					array_filter((array) $loc['parts']),
					array_filter((array) $map->parts)
				));
			}
		}

		// Missing what3words
		if ($settings->isW3WEnabled() && empty($map->what3words))
			$map->what3words = What3WordsService::convertLatLngToW3W($map->lat, $map->lng);
	}

	// Private Methods
	// =========================================================================

	/**
	 * Filters the query by location.
	 *
	 * Returns either `false` if we can't filter by location, or the location
	 * search string if we can.
	 *
	 * @param ElementQuery $query
	 * @param mixed        $value
	 * @param string       $table
	 *
	 * @return bool|string
	 * @throws Exception
	 */
	private function _searchLocation (ElementQuery $query, mixed $value, string $table): bool|string
	{
		$location = $value['location'];
		$country  = $value['country'] ?? null;
		$radius   = $value['radius'] ?? 50.0;
		$unit     = $value['unit'] ?? 'km';

		// Normalize location
		$location = GeoService::normalizeLocation($location, $country);

		// If we don't have a location, reduce the search radius to 0
		if (empty($location))
		{
			$location = ['lat' => 0, 'lng' => 0];
			$radius = 0;
		}

		// Always cast: these values are interpolated into the SQL below
		$lat = (float) $location['lat'];
		$lng = (float) $location['lng'];

		// Normalize radius
		$radius = is_numeric($radius) ? (float) $radius : 50.0;

		if (!is_finite($radius) || $radius < 0)
			$radius = 50.0;

		// Normalize unit
		$unit = GeoService::normalizeDistance($unit);

		// Base Distance
		$distance = $unit === 'km' ? '111.045' : '69.0';

		// Store for populating search result distance
		$this->_location = $location;
		$this->_distance = (float) $distance;

		// Search Query
		$search = str_replace(["\r", "\n", "\t"], '', "(
			$distance *
			DEGREES(
				ACOS(
					COS(RADIANS($lat)) *
					COS(RADIANS([[$table.lat]])) *
					COS(RADIANS($lng) - RADIANS([[$table.lng]])) +
					SIN(RADIANS($lat)) *
					SIN(RADIANS([[$table.lat]]))
				)
			)
		)");

		// Restrict the results
		$restrict = [
			'and',
			[
				'and',
				"[[$table.lat]] >= $lat - ($radius / $distance)",
				"[[$table.lat]] <= $lat + ($radius / $distance)",
			],
			[
				'and',
				"[[$table.lng]] >= $lng - ($radius / ($distance * COS(RADIANS($lat))))",
				"[[$table.lng]] <= $lng + ($radius / ($distance * COS(RADIANS($lat))))",
			]
		];

		// Filter the query
		$query
			->subQuery
			->addSelect($search . ' as [[distance]]')
			->andWhere($restrict)
			->andWhere([
				'not',
				['[[' . $table . '.lat]]' => null],
			]);

		if (Craft::$app->getDb()->driverName === 'pgsql')
			$query->subQuery->andWhere($search . ' <= ' . $radius);
		else
			$query->subQuery->andHaving('[[distance]] <= ' . $radius);

		return '[[distance]]';
	}

	/**
	 * Will replace the distance search with the correct query if available,
	 * or otherwise remove it.
	 *
	 * @param ElementQuery $query
	 * @param bool         $search
	 */
	private function _replaceOrderBy (ElementQuery $query, string $search = "")
	{
		$nextOrder = [];

		foreach ((array) $query->orderBy as $order => $sort)
		{
			if ($order === 'distance' && !empty($search)) $nextOrder[$search] = $sort;
			elseif ($order !== 'distance') $nextOrder[$order] = $sort;
		}

		$query->subQuery->orderBy($nextOrder);
		$query->orderBy($nextOrder);
	}

}
