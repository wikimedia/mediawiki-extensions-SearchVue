<?php

namespace SearchVue;

use MediaWiki\MediaWikiServices;
use MediaWiki\Output\OutputPage;
use MediaWiki\Preferences\Hook\GetPreferencesHook;
use MediaWiki\Search\Hook\ShowSearchHitTitleHook;
use MediaWiki\Search\ISearchResultSet;
use MediaWiki\Search\SearchResult;
use MediaWiki\Search\SearchWidgets\FullSearchResultWidget;
use MediaWiki\SpecialPage\Hook\SpecialPageBeforeExecuteHook;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Specials\Hook\SpecialSearchResultsAppendHook;
use MediaWiki\Specials\Hook\SpecialSearchResultsHook;
use MediaWiki\Specials\SpecialSearch;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use Wikimedia\HtmlArmor\HtmlArmor;

/**
 * @license GPL-2.0-or-later
 */
class Hooks implements
	SpecialPageBeforeExecuteHook,
	SpecialSearchResultsHook,
	SpecialSearchResultsAppendHook,
	ShowSearchHitTitleHook,
	GetPreferencesHook
{
	/**
	 * @var \stdClass[] holding the search result object.
	 */
	private $textMatches;

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/SpecialPageBeforeExecute
	 *
	 * @param SpecialPage $special
	 * @param string|null $subpage
	 * @return false|void false to abort the execution of the special page, "void" otherwise
	 */
	public function onSpecialPageBeforeExecute( $special, $subpage ) {
		if ( $special->getName() !== 'Search' ) {
			return;
		}
		$services = MediaWikiServices::getInstance();
		$searchPreviewEnabled = $this->isSearchPreviewIsEnabled( $special, $services );

		if ( $searchPreviewEnabled ) {
			$special->getOutput()->addModuleStyles( [ 'searchVue.styles' ] );
			$special->getOutput()->addModules( [ 'searchVue' ] );

			if ( $this->isMobileView( $special ) ) {
				$special->getOutput()->addModuleStyles( [ 'searchVue.mobile.styles' ] );
			}

			$repositoryApiBaseUri = $services->getMainConfig()->get( 'QuickViewMediaRepositoryApiBaseUri' );
			$repositorySearchUri = $services->getMainConfig()->get( 'QuickViewMediaRepositorySearchUri' );
			$repositoryUri = $services->getMainConfig()->get( 'QuickViewMediaRepositoryUri' );
			$searchFilterForQID = $services->getMainConfig()->get( 'QuickViewSearchFilterForQID' );
			$special->getOutput()->addJsConfigVars( [
				'wgQuickViewMediaRepositoryApiBaseUri' => $repositoryApiBaseUri,
				'wgQuickViewMediaRepositorySearchUri' => $repositorySearchUri,
				'wgQuickViewMediaRepositoryUri' => $repositoryUri,
				'wgQuickViewSearchFilterForQID' => $searchFilterForQID
			] );
		}
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/SpecialSearchResults
	 *
	 * @param string $term Search term
	 * @param ISearchResultSet|null &$titleMatches
	 * @param ISearchResultSet|null &$textMatches
	 * @return bool|void True or no return value to continue or false to abort
	 */
	public function onSpecialSearchResults( $term, &$titleMatches, &$textMatches ) {
		$this->textMatches = $this->formatResult( $textMatches );
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/SpecialSearchResultsAppend
	 *
	 * @param SpecialSearch $special SpecialSearch object ($this)
	 * @param OutputPage $out
	 * @param string $term Search term specified by the user
	 * @return bool|void True or no return value to continue or false to abort
	 */
	public function onSpecialSearchResultsAppend( $special, $out, $term ) {
		if ( $special->getName() !== 'Search' ) {
			return;
		}

		$out->addJsConfigVars(
			[
				'wgSpecialSearchTextMatches' => $this->textMatches,
			]
		);
	}

	/**
	 * Extract the searchResult information required by the extension UI
	 *
	 * @param ISearchResultSet|null $resultSet
	 * @return array
	 */
	private function formatResult( $resultSet ) {
		if ( !$resultSet ) {
			return [];
		}

		$services = MediaWikiServices::getInstance();
		$thumbnailProvider = $services->getSearchResultThumbnailProvider();

		// Get the thumbnails of all results in one call to support hook
		// handlers batching their queries.
		$results = $resultSet->extractResults();
		$titlesById = [];
		foreach ( $results as $result ) {
			$title = $result->getTitle();
			if ( $title && $title->getArticleID() ) {
				$titlesById[$title->getArticleID()] = $title;
			}
		}
		$thumbnailsById = $titlesById
			? $thumbnailProvider->getThumbnails( $titlesById, FullSearchResultWidget::THUMBNAIL_SIZE )
			: [];

		$formattedResultSet = [];

		foreach ( $results as $result ) {
			$title = $result->getTitle();
			if ( $title ) {
				$pageId = $title->getArticleID();
				if ( $pageId ) {
					$thumbnail = $thumbnailsById[$pageId] ?? null;
				} else {
					// The batch uses page ids as keys, we have to fetch
					// external pages one at a time.
					$thumbnails = $thumbnailProvider->getThumbnails(
						[ $title ],
						FullSearchResultWidget::THUMBNAIL_SIZE
					);
					$thumbnail = $thumbnails ? reset( $thumbnails ) : null;
				}

				$formattedResult = new \stdClass;
				$formattedResult->prefixedText = $title->getPrefixedText();
				$formattedResult->text = $result->getTextSnippet();

				// TODO: This is just required as a fallback until the following patch is merged:
				// https://gerrit.wikimedia.org/r/c/mediawiki/extensions/CirrusSearch/+/838165/
				if ( method_exists( $result, 'getTextSnippetField' ) ) {
					$formattedResult->snippetField = $result->getTextSnippetField();
				}

				if ( $thumbnail ) {
					$formattedResult->thumbnail = [
						'width' => $thumbnail->getWidth(),
						'height' => $thumbnail->getHeight(),
					];
				}
				$formattedResultSet[] = $formattedResult;
			}
		}

		return $formattedResultSet;
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/GetPreferences
	 * Adds a default-enabled preference to gate the feature
	 * @param User $user
	 * @param array &$prefs
	 */
	public function onGetPreferences( $user, &$prefs ) {
		$prefs['searchpreview'] = [
			'type' => 'toggle',
			'section' => 'searchoptions/searchmisc',
			'label-message' => 'searchvue-label',
			'help-message' => 'searchvue-help',
		];

		$prefs['searchpreview-tutorial-enabled'] = [
			'type' => 'api'
		];
	}

	/**
	 * Add data-prefixedText attribute to the search results
	 *
	 * @param Title &$title
	 * @param string|HtmlArmor|null &$titleSnippet
	 * @param SearchResult $result
	 * @param array $terms
	 * @param SpecialSearch $specialSearch
	 * @param string[] &$query
	 * @param string[] &$attributes
	 */
	public function onShowSearchHitTitle(
		&$title,
		&$titleSnippet,
		$result,
		$terms,
		$specialSearch,
		&$query,
		&$attributes
	) {
		$attributes[ 'data-prefixedtext' ] = $title->getPrefixedText();
	}

	/**
	 * Define if the extension should be enabled.
	 *
	 * @param SpecialPage $special
	 * @param MediaWikiServices $services
	 * @return bool|string
	 */
	private function isSearchPreviewIsEnabled( $special, $services ) {
		$userConfig = $services->getUserOptionsLookup();
		return $userConfig->getBoolOption( $special->getUser(), 'searchpreview' );
	}

	/**
	 * Define if the the current request is serving the mobile skin 'minerva'
	 *
	 * @param SpecialPage $special
	 * @return bool
	 */
	private function isMobileView( $special ) {
		return $special->getSkin()->getSkinName() === 'minerva';
	}
}
