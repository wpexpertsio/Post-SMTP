import ConnectionsGmailPromoCard from './ConnectionsGmailPromoCard';
import ConnectionsMailerHelpSidebar from './ConnectionsMailerHelpSidebar';
import ActiveMailersSidebar from '../../dashboard/components/v2/ActiveMailersSidebar';
import useConnections from '../hooks/useConnections';

const useConnectionsSidebarData = () => {
	const connectionsQuery = useConnections();
	const connections = connectionsQuery.data?.connections || [];
	return { connections, connectionsQuery };
};

/** Promo + active mailers (Figma sidebar upper column). */
export const ConnectionsChooseSidebarUpper = ( {
	selectedProvider = null,
	showActiveMailers = true,
} ) => {
	const { connections, connectionsQuery } = useConnectionsSidebarData();

	return (
		<>
			{ selectedProvider !== 'gmail_api' && <ConnectionsGmailPromoCard /> }
			{ showActiveMailers && (
				<ActiveMailersSidebar
					connections={ connections }
					connectionsQuery={ connectionsQuery }
					hideCta
					compactBadges
				/>
			) }
		</>
	);
};

/** Setup guide + expert help — aligns with configure panel when layout is split. */
export const ConnectionsChooseSidebarHelp = ( { selectedProvider = null } ) => {
	if ( ! selectedProvider ) {
		return null;
	}
	return <ConnectionsMailerHelpSidebar providerSlug={ selectedProvider } />;
};

/**
 * @param {'all'|'upper'|'lower'} [part] Use upper/lower on add-connection grid layout.
 */
const ConnectionsChooseSidebar = ( {
	selectedProvider = null,
	part = 'all',
	showActiveMailers = true,
} ) => {
	const upper = (
		<ConnectionsChooseSidebarUpper
			selectedProvider={ selectedProvider }
			showActiveMailers={ showActiveMailers }
		/>
	);
	const lower = (
		<ConnectionsChooseSidebarHelp selectedProvider={ selectedProvider } />
	);

	if ( part === 'upper' ) {
		return upper;
	}
	if ( part === 'lower' ) {
		return lower;
	}

	return (
		<div className="ps-v2-conn-choose__aside" data-figma-node="672:5901">
			{ upper }
			{ lower }
		</div>
	);
};

export default ConnectionsChooseSidebar;
