<?php

// add rk_live.... below
// give it all access read in your local build 
$api_key = '';

$q_status = 'active'; // excludes trialing
$mrr_cents = 0;
$starting_after = null;

do {
	$params = [
		'status' => $q_status,
		'limit' => 100,
	];
	if ($starting_after) {
		$params['starting_after'] = $starting_after;
	}

	$url = 'https://api.stripe.com/v1/subscriptions?' . http_build_query($params, '', '&');

	$ch = curl_init($url);
	curl_setopt_array($ch, [
		CURLOPT_USERPWD => $api_key . ':',
		CURLOPT_RETURNTRANSFER => true
	]);
	$resp = curl_exec($ch);
	curl_close($ch);

	$data = json_decode($resp, true);
	if (!isset($data['data'])) {
		print_r($resp); // show Stripe error if any
		exit;
	}

	foreach ($data['data'] as $sub) {
		$sub_cents = 0;

		// sum only MONTHLY items
		foreach (($sub['items']['data'] ?? []) as $item) {
			$p = $item['price'] ?? null;
			if (($p['recurring']['interval'] ?? null) !== 'month') continue;
			$unit = $p['unit_amount'] ?? 0; // cents
			$qty = $item['quantity'] ?? 1;
			$sub_cents += $unit * $qty;
		}

		// subscription-level discount (optional)
		if (!empty($sub['discount']['coupon'])) {
			$c = $sub['discount']['coupon'];
			if (isset($c['percent_off'])) {
				$sub_cents = (int) round($sub_cents * (1 - $c['percent_off'] / 100));
			}
			if (isset($c['amount_off'])) {
				$sub_cents -= (int) $c['amount_off'];
			}
		}

		if ($sub_cents < 0) $sub_cents = 0;
		$mrr_cents += $sub_cents;
	}

	$has_more = $data['has_more'] ?? false;
	$last = end($data['data']);
	$starting_after = $has_more && $last ? $last['id'] : null;
} while ($starting_after);

echo 'Real MRR: $' . number_format($mrr_cents / 100, 2)