<?php
/**
 * Maps for Craft CMS
 *
 * @link      https://ethercreative.co.uk
 * @copyright Copyright (c) 2019 Ether Creative
 */

namespace ether\simplemap\integrations\graphql;

use craft\gql\GqlEntityRegistry;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\InputType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

/**
 * Class MapPartsType
 *
 * @author  Ether Creative
 * @package ether\simplemap\integrations\graphql
 */
class MapPartsType
{

	public static function getName (): string
	{
		return 'Ether_MapParts';
	}

	public static function getFieldDefinitions (): array
	{
		return [
			'number'        => [
				'name'        => 'number',
				'type'        => Type::string(),
				'description' => 'The address name / number.',
			],
			'address' => [
				'name'        => 'address',
				'type'        => Type::string(),
				'description' => 'The street address.',
			],
			'name'          => [
				'name'        => 'name',
				'type'        => Type::string(),
				'description' => 'The name of the place, e.g. a business or building.',
			],
			'address2'      => [
				'name'        => 'address2',
				'type'        => Type::string(),
				'description' => 'The second address line, e.g. a suite or unit.',
			],
			'city'          => [
				'name'        => 'city',
				'type'        => Type::string(),
				'description' => 'The city.',
			],
			'postcode'      => [
				'name'        => 'postcode',
				'type'        => Type::string(),
				'description' => 'The postal code.',
			],
			'county'        => [
				'name'        => 'county',
				'type'        => Type::string(),
				'description' => 'The county.',
			],
			'state'         => [
				'name'        => 'state',
				'type'        => Type::string(),
				'description' => 'The state.',
			],
			'country'       => [
				'name'        => 'country',
				'type'        => Type::string(),
				'description' => 'The country.',
			],
			'countryCode'   => [
				'name'        => 'countryCode',
				'type'        => Type::string(),
				'description' => 'The ISO 3166-1 alpha-2 country code, e.g. GB.',
			],
			'stateCode'     => [
				'name'        => 'stateCode',
				'type'        => Type::string(),
				'description' => 'The state or region code, e.g. WI for Wisconsin.',
			],
		];
	}

	public static function getType (): Type
	{
		if ($type = GqlEntityRegistry::getEntity(static::class))
			return $type;

		return GqlEntityRegistry::createEntity(
			static::class,
			new ObjectType(
				[
					'name'   => static::getName(),
					'fields' => static::class . '::getFieldDefinitions',
				]
			)
		);
	}

	public static function getInputType (): InputType
	{
		$name = static::class . 'Input';

		if ($type = GqlEntityRegistry::getEntity($name))
			return $type;

		return GqlEntityRegistry::createEntity(
			$name,
			new InputObjectType([
				'name'   => static::getName() . 'Input',
				'fields' => static::class . '::getFieldDefinitions',
			])
		);
	}

}
