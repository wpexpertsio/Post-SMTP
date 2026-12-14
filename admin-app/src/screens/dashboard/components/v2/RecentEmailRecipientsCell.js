import { useState } from '@wordpress/element';
import { resolveLogRecipients } from '../../../../utils/format';

/**
 * Recent Emails "Email to" — first address; +N reveals additional recipients (hover or click).
 */
const RecentEmailRecipientsCell = ( { log } ) => {
	const [ pinned, setPinned ] = useState( false );
	const recipients = resolveLogRecipients( log );

	if ( recipients.length <= 1 ) {
		return <span>{ recipients[ 0 ] || '' }</span>;
	}

	const first = recipients[ 0 ];
	const rest = recipients.slice( 1 );
	const restLabel = rest.join( ', ' );

	return (
		<span className="ps-v2-recent-recipients">
			<span className="ps-v2-recent-recipients__first">{ first }</span>
			<span className="ps-v2-recent-recipients__more-wrap">
				<button
					type="button"
					className={ `ps-v2-recent-recipients__more${ pinned ? ' is-open' : '' }` }
					aria-expanded={ pinned }
					aria-label={ `${ rest.length } more recipients: ${ restLabel }` }
					title={ restLabel }
					onClick={ ( event ) => {
						event.stopPropagation();
						setPinned( ( open ) => ! open );
					} }
					onBlur={ ( event ) => {
						if ( ! event.currentTarget.parentElement?.contains( event.relatedTarget ) ) {
							setPinned( false );
						}
					} }
				>
					{ `, +${ rest.length }` }
				</button>
				<span className="ps-v2-recent-recipients__popover" role="tooltip">
					{ rest.map( ( email ) => (
						<span key={ email } className="ps-v2-recent-recipients__popover-line">
							{ email }
						</span>
					) ) }
				</span>
			</span>
		</span>
	);
};

export default RecentEmailRecipientsCell;