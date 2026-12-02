import { Link } from 'react-router-dom';
import MailerAvatar from '../../dashboard/components/MailerAvatar';
import { connectionLabel } from '../../../utils/providers';
import { connectionSubtitle } from '../model/connectionSubtitle';
import ConnectionStatusToggle from './ConnectionStatusToggle';
import { iconDelete, iconDeleteDisabled, iconDrag, iconEdit } from './connectionRowAssets';

const ConnectionRow = ( {
	connection,
	index,
	isPrimary,
	onToggleFallback,
	togglePending,
	onDelete,
	dragHandleProps,
	readOnly = false,
} ) => {
	const role = connection.role || ( isPrimary ? 'primary' : connection.fallback_enabled ? 'fallback' : 'inactive' );
	const subtitle = connectionSubtitle( connection );

	return (
		<li className="ps-v2-conn-row">
			{ ! readOnly ? (
				<button
					type="button"
					className="ps-v2-conn-row__handle"
					aria-label="Drag to reorder"
					{ ...dragHandleProps }
				>
					<img src={ iconDrag } alt="" width="8" height="15" aria-hidden="true" />
				</button>
			) : (
				<span className="ps-v2-conn-row__handle ps-v2-conn-row__handle--static" aria-hidden="true" />
			) }
			<div className="ps-v2-conn-row__avatar">
				<MailerAvatar provider={ connection.provider || connection.transport_type } />
			</div>
			<div className="ps-v2-conn-row__meta">
				<strong className="ps-v2-conn-row__title">{ connectionLabel( connection ) }</strong>
				{ subtitle ? <span className="ps-v2-conn-row__subtitle">{ subtitle }</span> : null }
			</div>
			<div className="ps-v2-conn-row__controls">
				<ConnectionStatusToggle
					role={ role }
					checked={ isPrimary ? true : Boolean( connection.fallback_enabled ) }
					disabled={
						readOnly ||
						togglePending ||
						( ! isPrimary && connection.can_toggle_fallback === false )
					}
					title={
						! isPrimary && connection.can_toggle_fallback === false
							? 'Drag this connection up to enable it as a fallback'
							: undefined
					}
					onChange={ ( enabled ) => onToggleFallback( index, enabled ) }
				/>
				{ ! readOnly && (
					<>
						<Link
							to={ `/connections/${ index }/edit` }
							className="ps-v2-conn-row__icon-btn"
							aria-label="Edit connection"
						>
							<img src={ iconEdit } alt="" width="35" height="35" />
						</Link>
						<button
							type="button"
							className="ps-v2-conn-row__icon-btn ps-v2-conn-row__icon-btn--danger"
							aria-label="Delete connection"
							disabled={ isPrimary }
							title={
								isPrimary
									? 'The primary connection cannot be deleted. Drag another connection to the top to change primary.'
									: undefined
							}
							onClick={ () => onDelete( index ) }
						>
							<img
								src={ isPrimary ? iconDeleteDisabled : iconDelete }
								alt=""
								width="13"
								height="15"
							/>
						</button>
					</>
				) }
			</div>
		</li>
	);
};

export default ConnectionRow;
