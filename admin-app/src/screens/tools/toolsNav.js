const REVERT_LEGACY_ITEM = {
	slug: 'revert-legacy',
	label: 'Revert back to Legacy',
	figmaNode: '672:8724',
	migratedOnly: true,
};

export const TOOLS_NAV = [
	{
		slug: 'send-test-email',
		label: 'Send Test Email',
		figmaNode: '547:6860',
	},
	{
		slug: 'check-connection',
		label: 'Check Connection',
		figmaNode: '547:6861',
	},
	{
		slug: 'diagnostic-report',
		label: 'Diagnostic Report',
		figmaNode: '547:6862',
	},
	{
		slug: 'import-export',
		label: 'Import Export',
		figmaNode: '547:6863',
	},
];

const RESET_PLUGIN_ITEM = {
	slug: 'reset-plugin',
	label: 'Reset Plugin',
	figmaNode: '547:6864',
};

/**
 * @param {boolean} canRevertLegacy Migrated cohort only (see PHP RevertLegacyToolService).
 */
export const getToolsNavItems = ( canRevertLegacy ) => {
	const items = [ ...TOOLS_NAV ];
	if ( canRevertLegacy ) {
		items.push( REVERT_LEGACY_ITEM );
	}
	items.push( RESET_PLUGIN_ITEM );
	return items;
};

export const DEFAULT_TOOL_SLUG = 'send-test-email';
