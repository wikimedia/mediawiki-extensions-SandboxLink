<?php
/**
 * Add a link to user's personal sandbox to personal tools menu.
 *
 * https://www.mediawiki.org/wiki/Extension:SandboxLink
 *
 * @file
 * @license MIT
 */

namespace MediaWiki\Extension\SandboxLink;

use MediaWiki\Config\Config;
use MediaWiki\MediaWikiServices;
use MediaWiki\Skin\Hook\SkinPreloadExistenceHook;
use MediaWiki\Skin\Hook\SkinTemplateNavigation__UniversalHook;
use MediaWiki\Skin\Skin;
use MediaWiki\Title\Title;
use Wikimedia\ArrayUtils\ArrayUtils;

class Hooks implements
	SkinPreloadExistenceHook,
	SkinTemplateNavigation__UniversalHook
{
	/** @var bool */
	private $disableAnon;

	/**
	 * @param Config $mainConfig
	 */
	public function __construct( Config $mainConfig ) {
		$this->disableAnon = $mainConfig->get( 'SandboxLinkDisableAnon' );
	}

	/**
	 * Return a Title for the page where the current user's sandbox is.
	 *
	 * @param Skin $skin For context
	 * @return Title|null
	 */
	private function getSandboxTitle( Skin $skin ) {
		if ( $this->disableAnon && !$skin->getUser()->isNamed() ) {
			return null;
		}

		$subpageMsg = $skin->msg( 'sandboxlink-subpage-name' )->inContentLanguage();
		if ( $subpageMsg->isDisabled() ) {
			return null;
		}
		$username = $skin->getUser()->getName();
		return Title::makeTitleSafe( NS_USER, $username . '/' . $subpageMsg->plain() );
	}

	/**
	 * Return a link descriptor for the page where the current user's sandbox is,
	 * relative to current title and in current language.
	 *
	 * @param Skin $skin For context
	 * @return array|null Link descriptor in a format accepted by PersonalUrls hook
	 */
	private function makeSandboxLink( Skin $skin ) {
		$currentTitle = $skin->getTitle();

		$title = $this->getSandboxTitle( $skin );
		if ( !$title ) {
			return null;
		}

		if ( $title->exists() ) {
			$redirectStore = MediaWikiServices::getInstance()->getRedirectStore();
			$redirect = Title::castFromLinkTarget( $redirectStore->getRedirectTarget( $title ) );
			if ( $redirect ) {
				if ( $redirect->exists() && $redirect->inNamespace( NS_USER ) && !$redirect->isExternal() ) {
					$title = $redirect;
					$href = $title->getLocalURL();
				} else {
					$href = $title->getLocalURL( [ 'redirect' => 'no' ] );
				}
			} else {
				$href = $title->getLocalURL();
			}
		} else {
			$query = [ 'action' => 'edit', 'redlink' => '1' ];

			$editintroMsg = $skin->msg( 'sandboxlink-editintro-pagename' )->inContentLanguage();
			if ( !$editintroMsg->isDisabled() ) {
				$query['editintro'] = $editintroMsg->plain();
			}

			$preloadMsg = $skin->msg( 'sandboxlink-preload-pagename' )->inContentLanguage();
			if ( !$preloadMsg->isDisabled() ) {
				$query['preload'] = $preloadMsg->plain();
			}

			$href = $title->getLocalURL( $query );
		}

		return [
			'id' => 'pt-sandbox',
			'text' => $skin->msg( 'sandboxlink-portlet-label' )->text(),
			'href' => $href,
			'link-class' => $title->exists() ? false : 'new',
			'icon' => 'sandbox',
			'exists' => $title->exists(),
			'active' => $title->equals( $currentTitle ),
		];
	}

	/**
	 * SkinPreloadExistence hook handler.
	 *
	 * Add the title of the page where the current user's sandbox is to link existence cache.
	 *
	 * @param Title[] &$titles
	 * @param Skin $skin
	 * @return bool true
	 */
	public function onSkinPreloadExistence( &$titles, $skin ) {
		$title = $this->getSandboxTitle( $skin );
		if ( $title ) {
			$titles[] = $title;
		}
		return true;
	}

	/**
	 * PersonalUrls hook handler.
	 *
	 * Possibly add a link to the page where the current user's sandbox is to personal tools menu.
	 *
	 * @param Skin $skin
	 * @param array &$links
	 */
	public function onSkinTemplateNavigation__Universal( $skin, &$links ): void {
		$link = $this->makeSandboxLink( $skin );
		if ( !$link ) {
			return;
		}

		$personalUrls = $links['user-menu'] ?? [];

		// Insert sandbox right after 'mytalk' if it exists, otherwise append to the end.
		// Reference: T413413.
		if ( isset( $personalUrls['mytalk'] ) ) {
			$personalUrls = ArrayUtils::insertAfter( $personalUrls, [
				'sandbox' => $link,
			], 'mytalk' );
		} else {
			$personalUrls['sandbox'] = $link;
		}

		$links['user-menu'] = $personalUrls;
	}
}
