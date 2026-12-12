<?php

namespace MediaWiki\Skins\Femiwiki\HookHandler;

use MediaWiki\Skins\Femiwiki\Constants;
use MediaWiki\User\Options\UserOptionsLookup;

class SmallElements implements
	\MediaWiki\Preferences\Hook\GetPreferencesHook,
	\MediaWiki\Hook\OutputPageBodyAttributesHook
	{

	public function __construct(
		private readonly UserOptionsLookup $userOptionsLookup
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function onGetPreferences( $user, &$preferences ) {
		$newPrefs = [
			Constants::PREF_KEY_LARGER_ELEMENTS => [
				'type' => 'toggle',
				'label-message' => 'prefs-femiwiki-large-elements-label',
				'help-message' => 'prefs-femiwiki-large-elements-help',
				'section' => 'rendering/skin/skin-prefs',
				'hide-if' => [ '!==', 'wpskin', Constants::SKIN_NAME ],
			]
		];

		$skinSectionIndex = array_search( 'skin', array_keys( $preferences ) );
		if ( $skinSectionIndex !== false ) {
			$newSectionIndex = $skinSectionIndex + 1;
			$preferences = array_slice( $preferences, 0, $newSectionIndex, true )
				+ $newPrefs
				+ array_slice( $preferences, $newSectionIndex, null, true );
		} else {
			$preferences += $newPrefs;
		}
	}

	/**
	 * @inheritDoc
	 */
	public function onOutputPageBodyAttributes( $out, $sk, &$bodyAttrs ): void {
		if ( $sk->getSkinName() !== Constants::SKIN_NAME ) {
			return;
		}
		$user = $sk->getUser();
		$registered = $user->isRegistered();
		$config = $sk->getConfig();

		if (
			( !$registered && $config->get( Constants::CONFIG_KEY_SMALL_ELEMENTS_FOR_ANONYMOUS_USER ) )
			|| ( $registered && !$this->userOptionsLookup->getBoolOption( $user, Constants::PREF_KEY_LARGER_ELEMENTS ) )
			) {
			$bodyAttrs['class'] ??= '';
			$bodyAttrs['class'] .= ' fw-legacy-small-elements';
		}
	}
}
