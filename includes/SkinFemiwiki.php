<?php

namespace MediaWiki\Skins\Femiwiki;

use MediaWiki\Language\Language;
use MediaWiki\SpecialPage\SpecialPageFactory;
use MediaWiki\User\Options\UserOptionsLookup;
use OOUI\ButtonWidget;
use OutputPage;
use SkinMustache;
use SkinTemplate;
use SpecialPage;

/**
 * Skin subclass for Femiwiki
 *
 * @ingroup Skins
 * @internal
 */
class SkinFemiwiki extends SkinMustache {

	/** @var array|null The history tab, which is listed in the toolbox instead of the views */
	private ?array $historyItem = null;

	/** @var array|null The sidebar, once the skin has changed it */
	private ?array $processedSidebar = null;

	private const ACCOUNT_ACTION_IDS = [ 'pt-createaccount', 'pt-login', 'pt-login-private' ];

	/**
	 * @param UserOptionsLookup $userOptionsLookup
	 * @param Language $contentLanguage
	 * @param SpecialPageFactory $specialPageFactory
	 * @param mixed $mobileContext The MobileFrontend.Context service, or null without MobileFrontend
	 * @param array $options
	 */
	public function __construct(
		private readonly UserOptionsLookup $userOptionsLookup,
		private readonly Language $contentLanguage,
		private readonly SpecialPageFactory $specialPageFactory,
		private readonly mixed $mobileContext,
		array $options
	) {
		parent::__construct( $options );
	}

	/**
	 * @inheritDoc
	 */
	public function getDefaultModules() {
		$user = $this->getUser();
		$registered = $user->isRegistered();
		$config = $this->getConfig();
		$userOptionsLookup = $this->userOptionsLookup;

		if ( $this->shouldShowShare() ) {
			$this->options['scripts'][] = 'skins.femiwiki.share';
		}
		if (
			( !$registered && $config->get( Constants::CONFIG_KEY_SMALL_ELEMENTS_FOR_ANONYMOUS_USER ) )
			|| ( $registered && !$userOptionsLookup->getBoolOption( $user, Constants::PREF_KEY_LARGER_ELEMENTS ) )
			) {
			$this->options['styles'][] = 'skins.femiwiki.smallElements';
		}
		return parent::getDefaultModules();
	}

	/**
	 * @inheritDoc
	 */
	public function getTemplateData(): array {
		$skin = $this;
		$out = $skin->getOutput();
		$title = $out->getTitle();
		$config = $this->getConfig();
		$parentData = parent::getTemplateData();
		[ $sidebar, $toolbox ] = $this->getSidebar( $parentData['data-portlets-sidebar'] );
		$toolbox = $this->prependHistory( $toolbox );

		$portlets = $parentData['data-portlets'];
		[ $accountActions, $userItems ] = $this->splitAccountActions( array_merge(
			$portlets['data-user-page']['array-items'] ?? [],
			$portlets['data-user-menu']['array-items'] ?? []
		) );
		$extendedUserMenu = [
			'html-items' => $userItems,
		] + $portlets['data-user-menu'];
		if ( $userItems === '' ) {
			$extendedUserMenu['class'] .= ' emptyPortlet';
		}

		$commonSkinData = array_merge_recursive( $parentData, [
			'html-account-actions' => $accountActions,
			'data-user-menu-extended' => $extendedUserMenu,
			'data-sidebar' => $sidebar,
			'html-heading-language-attributes' => $this->prepareHeadingLanguageAttributes(),
			'html-share-button' => $this->getShare(),
			'data-toolbox' => $toolbox,
			'html-lastmod' => $this->extractLastmod( $parentData ),
			'has-footer-icons' => $config->get( Constants::CONFIG_KEY_SHOW_FOOTER_ICONS ),
			'has-indicator' => count( $parentData['array-indicators'] ) !== 0,
			'data-page-toc' => $this->getPageToc( $parentData ),
			'data-special-nav' => $this->getSpecialNav( $portlets['data-associated-pages'] ?? null ),

			// links
			'link-recentchanges' => SpecialPage::getTitleFor( 'Recentchanges' )->getLocalUrl(),
			'link-random' => SpecialPage::getTitleFor( 'Randompage' )->getLocalUrl(),
			'link-history' => $title->getLocalURL( 'action=history' ),
		] );

		return $commonSkinData;
	}

	/**
	 * The table of contents, drawn outside the content. It shows where the parser would have put
	 * one in the content: four or more headings, __TOC__ or __FORCETOC__, and no __NOTOC__.
	 */
	private function getPageToc( array $data ): ?array {
		if ( !$this->getOutput()->isTOCEnabled() || empty( $data['data-toc']['array-sections'] ) ) {
			return null;
		}
		return $data['data-toc'];
	}

	/**
	 * The links between related special pages, such as the watchlist and its editor, drawn as a
	 * list beside the content, or in a drawer, instead of as icons under the title.
	 */
	private function getSpecialNav( ?array $associatedPages ): ?array {
		$title = $this->getTitle();
		if ( !$associatedPages || !$title || !$title->isSpecialPage() || $associatedPages['html-items'] === '' ) {
			return null;
		}
		return $associatedPages;
	}

	/**
	 * Adds the skin's items and icons once every hook has run, takes the history tab out of the
	 * views, where the skin does not show it, and turns the read tab into a link back to the
	 * current page on old revisions and diffs.
	 * @inheritDoc
	 */
	protected function runOnSkinTemplateNavigationHooks( SkinTemplate $skin, &$content_navigation ) {
		parent::runOnSkinTemplateNavigationHooks( $skin, $content_navigation );
		$this->newPortlet()->processNavigation( $skin, $content_navigation );
		if ( isset( $content_navigation['views']['history'] ) ) {
			$this->historyItem = $content_navigation['views']['history'];
			unset( $content_navigation['views']['history'] );
		}
		$this->unselectReadTab( $content_navigation );
	}

	/**
	 * Removes site-scope tools and adds icons once every SidebarBeforeOutput handler has run.
	 * @inheritDoc
	 */
	public function buildSidebar() {
		if ( $this->processedSidebar === null ) {
			$sidebar = parent::buildSidebar();
			$this->newPortlet()->processSidebar( $sidebar );
			$this->processedSidebar = $sidebar;
		}
		return $this->processedSidebar;
	}

	/**
	 * The stylesheet hides the selected read tab, which would only link to the page being read.
	 * An old revision or a diff is not the current page, so the tab is shown there as a link.
	 */
	private function unselectReadTab( array &$content_navigation ): void {
		$request = $this->getRequest();
		if (
			!isset( $content_navigation['views']['view'] )
			|| ( !$request->getCheck( 'oldid' ) && !$request->getCheck( 'diff' ) )
		) {
			return;
		}
		$content_navigation['views']['view']['class'] = false;
	}

	/**
	 * Lists the history tab first in the toolbox, a group every reader sees, so that it does not
	 * open a column of its own.
	 */
	private function prependHistory( ?array $toolbox ): ?array {
		if ( !$toolbox || !$this->historyItem ) {
			return $toolbox;
		}
		// Core sets the id after the hooks, and the id gives the access key and the icon.
		$item = [ 'id' => 'ca-history' ] + $this->historyItem;
		Portlet::addIconToListItem( $item, 'history' );
		$toolbox['html-items'] = $this->makeListItem( 'history', $item ) . $toolbox['html-items'];
		return $toolbox;
	}

	// Returns the HTML of the sign-up and log-in items, and of the other items
	private function splitAccountActions( array $items ): array {
		$account = '';
		$rest = '';
		foreach ( $items as $item ) {
			if ( in_array( $item['id'] ?? '', self::ACCOUNT_ACTION_IDS, true ) ) {
				$account .= $item['html-item'];
			} else {
				$rest .= $item['html-item'];
			}
		}
		return [ $account, $rest ];
	}

	private function extractLastmod( array $data ): ?string {
		if ( empty( $data['data-last-modified']['text'] ) ) {
			return null;
		}
		return $data['data-last-modified']['text'];
	}

	/**
	 * Returns divided data for the sidebar and toolbox. 'data-portlets-sidebar' is divided into two
	 * parts, which is useful for Vector, but not useful for other skins.
	 */
	protected function getSidebar( array $portletsSidebar ): array {
		$sidebar = [
			$portletsSidebar['data-portlets-first'],
			...$portletsSidebar['array-portlets-rest']
		];
		$ids = array_map( static function ( $portlet ) {
			return $portlet['id'];
		}, $sidebar );
		$toolboxId = array_search( 'p-tb', $ids );
		$toolbox = $sidebar[$toolboxId] ?? null;
		array_splice( $sidebar, $toolboxId, 1 );

		return [ $sidebar, $toolbox ];
	}

	/**
	 * @return bool
	 */
	protected function shouldShowShare() {
		$title = $this->getOutput()->getTitle();
		if ( !$title ) {
			return false;
		}
		return $title->getArticleID() !== 0;
	}

	/**
	 * @return string|null
	 */
	protected function getShare() {
		if ( !$this->shouldShowShare() ) {
			return null;
		}
		return (string)new ButtonWidget( [
			'id' => 'p-share',
			'classes' => [ 'fw-button' ],
			'infusable' => true,
			'icon' => 'share',
			'title' => $this->msg( 'skin-femiwiki-share-tooltip' )->escaped(),
			'framed' => false,
			'invisibleLabel' => true
		] );
	}

	/**
	 * @return string HTML attributes
	 */
	protected function prepareHeadingLanguageAttributes() {
		$config = $this->getConfig();
		if ( !$config->get( Constants::CONFIG_KEY_USE_PAGE_LANG_FOR_HEADING ) ) {
			return parent::prepareUserLanguageAttributes();
		}
		// Use page language for the first heading.
		$title = $this->getOutput()->getTitle();
		$pageLang = $this->getOutput()->getLanguage();
		$pageLangCode = $pageLang->getHtmlCode();
		$pageLangDir = $pageLang->getDir();
		$contLang = $this->contentLanguage;
		if (
			$pageLangCode !== $contLang->getHtmlCode() ||
			$pageLangDir !== $contLang->getDir()
		) {
			$escPageLang = htmlspecialchars( $pageLangCode );
			$escPageDir = htmlspecialchars( $pageLangDir );
			// Attributes must be in double quotes because htmlspecialchars() doesn't
			// escape single quotes
			return " lang=\"$escPageLang\" dir=\"$escPageDir\"";
		}
		return '';
	}

	private function newPortlet(): Portlet {
		return new Portlet( $this->specialPageFactory, $this->mobileContext );
	}

	private static function getIconId( string $menuName, string $itemKey ): string {
		switch ( $menuName ) {
			case 'user-menu':
				return 'pt-' . $itemKey;
			default:
				return 'ca-' . $itemKey;
		}
	}

	/**
	 * Says on <html> whether the reader keeps the ToC and the right column beside the content.
	 * Logged-out readers keep it in a cookie, which core applies to the cached page before it is
	 * drawn; named users keep it in their options.
	 */
	private function addPinnedClasses( OutputPage $out ): void {
		$user = $this->getUser();
		$userOptionsLookup = $this->userOptionsLookup;
		foreach ( Constants::PINNED_CLIENTPREFS as $option => $clientPref ) {
			$pinned = !$user->isNamed() || $userOptionsLookup->getBoolOption( $user, $option );
			$out->addHtmlClasses( $clientPref . '-clientpref-' . ( $pinned ? '1' : '0' ) );
		}
	}

	/**
	 * Extends Skin::initPage.
	 *
	 * @inheritDoc
	 */
	public function initPage( OutputPage $out ) {
		$out->addMeta( 'viewport', 'width=device-width, initial-scale=1.0' );

		// Favicons
		$headItems = $this->getConfig()->get( Constants::CONFIG_HEAD_ITEMS );
		if ( $headItems ) {
			$out->addHeadItems( $headItems );
		}

		$this->addPinnedClasses( $out );

		# Always enable OOUI because OOUI icons are used in FemiwikiTemplate class
		$out->enableOOUI();
		parent::initPage( $out );
	}
}
