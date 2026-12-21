<?php
/**
 * Maps for Craft CMS
 *
 * @link      https://ethercreative.co.uk
 * @copyright Copyright (c) 2019 Ether Creative
 */

namespace ether\simplemap\models;

use craft\helpers\StringHelper;

/**
 * Class EmbedOptions
 *
 * @author  Ether Creative
 * @package ether\simplemap\models
 */
class EmbedOptions extends StaticOptions
{

	// Properties
	// =========================================================================

	/** @var string|null The ID of the map (unique ID will be generated if null) */
	public ?string $id = null;

	/** @var array Options to be passed to the JS map */
	public array $options = [];

	// Constructor
	// =========================================================================

	public function __construct ($config = [])
	{
		parent::__construct($config);

		// The ID is also used as the map's JavaScript variable name, so it
		// must start with a letter
		if (!$this->id)
			$this->id = 'map_' . StringHelper::randomString(16);
	}

}
