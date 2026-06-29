import React from 'react';
import { BoardingQuoteLineItem, formatMoney } from './utils';

export function QuoteEstimate(props: { quote: Record<string, unknown> }): React.ReactElement {
	const { quote } = props;
	const lineItems = Array.isArray(quote.line_items)
		? (quote.line_items as BoardingQuoteLineItem[])
		: [];
	const currency = typeof quote.currency === 'string' ? quote.currency : 'USD';
	const total = typeof quote.total === 'number' ? quote.total : 0;
	const nights = typeof quote.nights === 'number' ? quote.nights : null;
	const petCount = typeof quote.pet_count === 'number' ? quote.pet_count : null;
	const priceApplication =
		typeof quote.price_application === 'string' ? quote.price_application : '';
	const discountTotal = typeof quote.discount_total === 'number' ? quote.discount_total : 0;
	const discountLabel = typeof quote.discount_label === 'string' ? quote.discount_label : '';
	const quoteOnly =
		priceApplication === 'quote_only' ||
		(total <= 0 && lineItems.every((li) => !li.total || li.total <= 0));

	return (
		<div className="kfvet-bw-quote">
			<h4>Estimate</h4>
			{nights != null && nights > 0 ? (
				<p className="kfvet-bw-muted">
					{nights} night{nights === 1 ? '' : 's'}
					{petCount != null && petCount > 1 ? ` · ${petCount} pets` : ''}
				</p>
			) : null}
			{lineItems.length > 0 ? (
				<ul className="kfvet-bw-quote-lines">
					{lineItems.map((li, idx) => (
						<li key={idx}>
							{li.label || li.code || 'Item'}
							{li.qty != null && li.qty > 1 ? ` (${li.qty})` : ''}
							{': '}
							{li.total != null && li.total > 0
								? formatMoney(li.total, currency)
								: quoteOnly
									? '—'
									: formatMoney(0, currency)}
						</li>
					))}
				</ul>
			) : null}
			{discountTotal > 0 ? (
				<p className="kfvet-bw-muted">
					Discount: −{formatMoney(discountTotal, currency)}
					{discountLabel ? ` (${discountLabel})` : ''}
				</p>
			) : null}
			{quoteOnly && total <= 0 ? (
				<p className="kfvet-bw-muted">
					Your facility will confirm pricing when they review this request.
				</p>
			) : (
				<p className="kfvet-bw-quote-total">
					<strong>Total: {formatMoney(total, currency)}</strong>
				</p>
			)}
		</div>
	);
}
