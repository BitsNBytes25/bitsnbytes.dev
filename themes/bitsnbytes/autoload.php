<?php

use MarkdownMaster\Events\RenderPageViewEvent;
use CMSAuthor\CMSAuthor;
use MarkdownMaster\Config;
use Sohophp\SchemaOrg\Thing\Product;
use Sohophp\SchemaOrg\Thing\CreativeWork\Review;
use Sohophp\SchemaOrg\Thing\Intangible\Rating;
use Sohophp\SchemaOrg\Thing\Organization;
use Sohophp\SchemaOrg\Thing\Person;

RenderPageViewEvent::Subscribe(function (RenderPageViewEvent $e) {
	$review_data = $e->file->getMeta('review');
	if (!$review_data) {
		// No review data, just skip out early
		return;
	}

	$reviewRating = $review_data['rating'] ?? 0;
	if (!$reviewRating && isset($review_data['ratings'])) {
		// Calculate the overall score based off the individual ratings
		$score = 0;
		$num = 0;
		foreach ($review_data['ratings'] as $rating) {
			if (isset($rating['rating'])) {
				$score += $rating['rating'];
				$num++;
			}
		}
		$reviewRating = $score / $num;
	}

	if (!$reviewRating) {
		// Still no review score, then no review to publish!
		return;
	}

	// Build the top-level Product object
	$product = new Product();
	$product->name($review_data['product'] ?? $e->file->getMeta('title'));
	$purchaseInfo = $review_data['purchase'] ?? [];
	if (isset($purchaseInfo['url'])) {
		$product->url($purchaseInfo['url']);
	}
	$image = $e->file->getMeta('image');
	if ($image) {
		if (is_array($image) && isset($image['src'])) {
			$product->addImage($image['src']);
		}
		elseif (is_string($image)) {
			$product->addImage($image);
		}
	}

	// Build the actual review
	$review = new Review();
	$review
		->name($e->file->getMeta('title'))
		->setReviewBody($e->file->getMeta('excerpt'));
	$publishedDate = $e->file->getPublishedDateAsTimestamp();
	if ($publishedDate) {
		$review->datePublished(date('Y-m-d', $publishedDate));
	}
	$product->addReview($review);

	// Each review needs a review rating
	$rating = new Rating();
	$rating
		->ratingValue($reviewRating)
		->bestRating(5)
		->worstRating(0);
	$review->addReviewRating($rating);

	// Add this site as a publisher of the review
	$publisher = new Organization();
	$publisher
		->name(Config::GetSiteName())
		->url(Config::GetHost() . Config::GetWebPath());
	$icon = Config::FindIcon(1200);
	if ($icon) {
		$publisher->addImage(Config::GetHost() . $icon['src']);
	}
	$review->publisher($publisher);

	// Allow author information to be attached to the review
	$authorFile = CMSAuthor::GetAuthor($e->file->getMeta('author'));
	if ($authorFile) {
		$author = new Person();
		$author->name($authorFile->getMeta('title'))->url($authorFile->url);
		$review->author($author);
	}

	$e->view->headScripts[] = '<script type="application/ld+json" id="json-ld-schema">' . json_encode($product) . '</script>';
});
