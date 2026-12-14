<?php

namespace MediaWiki\Skins\Femiwiki\HookHandler;

use ConfigFactory;
use MediaWiki\Html\Html;
use MediaWiki\ResourceLoader as RL;
use MediaWiki\Skins\Femiwiki\Constants;

class DefaultHooks implements
	\MediaWiki\Parser\Hook\GetLinkColoursHook,
	\MediaWiki\Linker\Hook\HtmlPageLinkRendererBeginHook,
	\MediaWiki\Skin\Hook\SkinPageReadyConfigHook
	{

	private const LINK_CLASS = 'fw-link';

	private ConfigFactory $configFactory;

	public function __construct( ConfigFactory $configFactory ) {
		$this->configFactory = $configFactory;
	}

	/**
	 * Replaces the legacy search suggestions with Codex TypeaheadSearch.
	 * @inheritDoc
	 */
	public function onSkinPageReadyConfig( RL\Context $context, array &$config ): void {
		if ( $context->getSkin() === Constants::SKIN_NAME ) {
			$config['searchModule'] = 'skins.femiwiki.search';
		}
	}

	/**
	 * Adds default class to links which are not either 'external', 'stub', 'interwiki', etc to
	 * apply styles to all links.
	 *
	 * Links in pages parsed by Parsoid do not go through LinkRenderer, so
	 * onGetLinkColours() covers them.
	 *
	 * @inheritDoc
	 */
	public function onHtmlPageLinkRendererBegin( $linkRenderer, $target, &$text,
		&$customAttribs, &$query, &$ret
	) {
		if ( !$this->shouldAddLinkClass() ) {
			return;
		}

		$customAttribs['class'] = Html::expandClassList( [
			Html::expandClassList( $customAttribs['class'] ?? [] ),
			self::LINK_CLASS,
		] );
	}

	/**
	 * Adds the same class as onHtmlPageLinkRendererBegin() to wikilinks in parsed content.
	 * Parsoid adds these classes to its links. The legacy parser passes them to LinkRenderer,
	 * which drops the duplicate added by onHtmlPageLinkRendererBegin().
	 *
	 * @inheritDoc
	 */
	public function onGetLinkColours( $linkcolour_ids, &$colours, $title ) {
		if ( !$this->shouldAddLinkClass() ) {
			return;
		}

		foreach ( $colours as &$classes ) {
			$classes = Html::expandClassList( [ $classes, self::LINK_CLASS ] );
		}
	}

	private function shouldAddLinkClass(): bool {
		return (bool)$this->configFactory->makeConfig( Constants::CONFIG_NAME )
			->get( Constants::CONFIG_ADD_LINK_CLASS );
	}
}
