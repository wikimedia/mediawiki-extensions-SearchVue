<?php

namespace SearchVue\Tests\Integration;

use MediaWiki\Search\Entity\SearchResultThumbnail;
use MediaWiki\Search\SearchResult;
use MediaWiki\Search\SearchResultThumbnailProvider;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use MockSearchResultSet;
use SearchVue\Hooks;
use Wikimedia\TestingAccessWrapper;

/**
 * @covers \SearchVue\Hooks
 * @group Database
 */
class HooksTest extends MediaWikiIntegrationTestCase {

	public function testThumbnailsInOneProviderCall() {
		$titles = [];
		foreach ( [ 'One', 'Two', 'Three' ] as $name ) {
			$titles[] = $this->getExistingTestPage( "SearchVue HooksTest $name" )->getTitle();
		}
		$pageIds = array_map( static fn ( Title $title ) => $title->getArticleID(), $titles );
		$titles[] = Title::makeTitle( NS_MAIN, 'SearchVue_HooksTest_missing' );

		$calls = [];
		$thumbnailPageId = $pageIds[1];
		$thumbnail = new SearchResultThumbnail(
			'image/png', null, 60, 40, null, 'https://example.org/thumb.png', 'Thumb.png'
		);
		$thumbnailProvider = $this->createNoOpMock( SearchResultThumbnailProvider::class, [ 'getThumbnails' ] );
		$thumbnailProvider->method( 'getThumbnails' )->willReturnCallback(
			static function ( array $pageIdentities ) use ( &$calls, $thumbnailPageId, $thumbnail ) {
				$calls[] = array_keys( $pageIdentities );
				return isset( $pageIdentities[$thumbnailPageId] ) ? [ $thumbnailPageId => $thumbnail ] : [];
			}
		);
		$this->setService( 'SearchResultThumbnailProvider', $thumbnailProvider );

		$hooks = new Hooks();
		$titleMatches = null;
		$results = array_map( SearchResult::newFromTitle( ... ), $titles );
		$results[] = SearchResult::newFromTitle( null );
		$textMatches = new MockSearchResultSet( $results );
		$hooks->onSpecialSearchResults( 'term', $titleMatches, $textMatches );

		// One call for the pages, one for the title without a page ID.
		// The result without a title is not in the output.
		$this->assertSame( [ $pageIds, [ 0 ] ], $calls );
		$formatted = TestingAccessWrapper::newFromObject( $hooks )->textMatches;
		$this->assertSame(
			[ null, [ 'width' => 60, 'height' => 40 ], null, null ],
			array_map( static fn ( $result ) => $result->thumbnail ?? null, $formatted )
		);
	}
}
