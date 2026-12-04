import { useState, useEffect } from '@wordpress/element';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import QueryState from '../../../components/ui/QueryState';
import useConnections from '../hooks/useConnections';
import useConnectionMutations from '../hooks/useConnectionMutations';
import ConnectionEmptyState from '../components/ConnectionEmptyState';
import ConnectionsChooseSidebar from '../components/ConnectionsChooseSidebar';
import SortableConnectionList from '../components/dnd/SortableConnectionList';
import FormNotice from '../components/FormNotice';
import { getAdminConfig } from '../../../config/admin';

const ConnectionsManageView = () => {
	const location = useLocation();
	const navigate = useNavigate();
	const mailerLocked = Boolean( getAdminConfig().mailerConfigLocked );
	const [ notice, setNotice ] = useState( null );
	const connectionsQuery = useConnections();

	useEffect( () => {
		const flash = location.state?.connectionNotice;
		if ( ! flash?.message ) {
			return;
		}
		setNotice( { type: flash.type || 'success', message: flash.message } );
		navigate( location.pathname, { replace: true, state: {} } );
	}, [ location.pathname, location.state, navigate ] );
	const { reorder, toggleFallback, remove } = useConnectionMutations();

	const connections = connectionsQuery.data?.connections || [];
	const isLegacy = connectionsQuery.data?.is_legacy;
	const isEmpty = connections.length === 0;

	const handleReorder = async ( order ) => {
		setNotice( null );
		try {
			await reorder.mutateAsync( order );
		} catch ( err ) {
			setNotice( { type: 'error', message: err?.message || 'Could not save order.' } );
		}
	};

	const handleToggle = async ( index, enabled ) => {
		setNotice( null );
		try {
			await toggleFallback.mutateAsync( { index, enabled } );
		} catch ( err ) {
			setNotice( { type: 'error', message: err?.message || 'Could not update fallback.' } );
		}
	};

	const handleDelete = async ( index ) => {
		if ( index === 0 ) {
			setNotice( {
				type: 'error',
				message: 'The primary connection cannot be deleted. Reorder the list to change which connection is primary.',
			} );
			return;
		}
		if ( ! window.confirm( 'Delete this connection?' ) ) {
			return;
		}
		setNotice( null );
		try {
			await remove.mutateAsync( index );
		} catch ( err ) {
			setNotice( { type: 'error', message: err?.message || 'Could not delete connection.' } );
		}
	};

	return (
		<div className="ps-v2-conn-page" data-figma-node="672:5182">
			<FormNotice
				type={ notice?.type }
				message={ notice?.message }
				onDismiss={ () => setNotice( null ) }
			/>

			<div
				className={
					isEmpty ? 'ps-v2-conn-layout ps-v2-conn-layout--empty' : 'ps-v2-conn-layout'
				}
				data-figma-node={ isEmpty ? '1055:27776' : '672:5182' }
			>
				<QueryState
					isLoading={ connectionsQuery.isLoading }
					isError={ connectionsQuery.isError }
					error={ connectionsQuery.error }
				>
					{ isLegacy && (
						<FormNotice
							type="error"
							message="Legacy storage active — complete migration to manage connections here."
						/>
					) }
					{ isEmpty ? (
						<>
							<ConnectionEmptyState mailerLocked={ mailerLocked } />
							<div className="ps-v2-conn-empty-aside" data-figma-node="1971:24386">
								<ConnectionsChooseSidebar showActiveMailers={ false } part="upper" />
							</div>
						</>
					) : (
						<>
							<section className="ps-v2-conn-panel ps-v2-conn-panel--main">
								<header className="ps-v2-conn-panel__head">
									<div className="ps-v2-conn-panel__intro">
										<h2 className="ps-v2-conn-panel__title">Your Connections</h2>
										<p className="ps-v2-conn-panel__helper">
											Primary sends mail. Fallback is backup. Inactive stays ready to switch.
										</p>
									</div>
									<div className="ps-v2-conn-panel__actions">
										{ ! mailerLocked && (
											<Link to="/connections/add" className="ps-v2-conn-add-btn">
												Add connection
											</Link>
										) }
									</div>
								</header>

								<SortableConnectionList
									connections={ connections }
									onReorder={ handleReorder }
									onToggleFallback={ handleToggle }
									togglePending={ toggleFallback.isPending }
									onDelete={ handleDelete }
									readOnly={ mailerLocked }
								/>
								<p className="ps-v2-conn-legend">
									<strong>Primary</strong> sends every email · <strong>Fallback</strong> takes over if
									it fails · <strong>Inactive</strong> is saved for later.
								</p>
							</section>

							<ConnectionsChooseSidebar showActiveMailers={ false } />
						</>
					) }
				</QueryState>
			</div>
		</div>
	);
};

export default ConnectionsManageView;
