import { useState } from '@wordpress/element';
import { Navigate } from 'react-router-dom';
import { getAdminConfig } from '../../../config/admin';
import iconFromDetailsInfo from '../../../assets/settings/icon-general-from-info.svg';
import FormNotice from '../../connections/components/FormNotice';
import useRevertLegacy from '../hooks/useRevertLegacy';
import { TOOLS_NAV_ICONS } from '../toolsNavAssets';

const RevertLegacyPanel = () => {
	const config = getAdminConfig();
	const canRevert = Boolean( config.canRevertLegacy );
	const { bootstrapQuery, acknowledgeMutation, revertMutation } = useRevertLegacy();
	const [ notice, setNotice ] = useState( null );

	if ( ! canRevert ) {
		return <Navigate to="/tools/send-test-email" replace />;
	}

	const data = bootstrapQuery.data;
	const copy = data?.copy || {};
	const rollback = data?.rollback || {};

	if ( bootstrapQuery.isLoading ) {
		return <p className="ps-v2-tools-loading">Loading…</p>;
	}

	if ( bootstrapQuery.isError || ! data?.available ) {
		return <FormNotice type="error" message="Could not load Revert to Legacy settings." />;
	}

	const handleRevert = async () => {
		setNotice( null );
		const forceUiOnly = ! rollback.can_full_revert;

		if ( forceUiOnly ) {
			const confirmText =
				copy.confirm_ui_only ||
				'Switch to legacy admin without restoring credentials?';
			if ( ! window.confirm( confirmText ) ) {
				return;
			}
		}

		try {
			const result = await revertMutation.mutateAsync( forceUiOnly );
			if ( result?.success ) {
				window.location.href = config.adminUrls?.legacyDashboard || '/wp-admin/admin.php?page=postman';
				return;
			}
			setNotice( {
				type: 'error',
				message: result?.message || 'Could not revert to legacy.',
			} );
		} catch ( err ) {
			setNotice( {
				type: 'error',
				message: err?.message || 'Could not revert to legacy.',
			} );
		}
	};

	const handleAcknowledge = async () => {
		setNotice( null );
		try {
			const result = await acknowledgeMutation.mutateAsync();
			setNotice( {
				type: 'success',
				message:
					result?.message ||
					copy.acknowledged_message ||
					'Thanks — you can reopen this tool anytime from Tools.',
			} );
		} catch ( err ) {
			setNotice( {
				type: 'error',
				message: err?.message || 'Could not save acknowledgment.',
			} );
		}
	};

	const showBanner = ! data.acknowledged;

	return (
		<div className="ps-v2-tools-revert-legacy" data-figma-node="672:8724">
			<header className="ps-v2-tools-panel__hero" data-figma-node="672:8726">
				<div className="ps-v2-tools-panel__hero-icon" aria-hidden="true">
					<img src={ TOOLS_NAV_ICONS[ 'revert-legacy' ] } alt="" width="24" height="24" />
				</div>
				<div>
					<h2 className="ps-v2-tools-panel__title">{ copy.title || 'Revert back to Legacy' }</h2>
					<p className="ps-v2-tools-panel__lead">
						{ copy.lead || 'Switch back to the previous Post SMTP interface.' }
					</p>
				</div>
			</header>

			<FormNotice
				type={ notice?.type }
				message={ notice?.message }
				onDismiss={ () => setNotice( null ) }
			/>

			<div className="ps-v2-tools-form-card ps-v2-tools-revert-legacy__card" data-figma-node="672:8733">
				{ showBanner && (
					<div className="ps-v2-tools-revert-legacy__banner" data-figma-node="1527:19688">
						<img
							className="ps-v2-tools-revert-legacy__banner-icon"
							src={ iconFromDetailsInfo }
							alt=""
							width="15"
							height="15"
						/>
						<p className="ps-v2-tools-revert-legacy__banner-text">
							{ copy.banner || 'Legacy Post SMTP Experience active' }
						</p>
					</div>
				) }

				<p className="ps-v2-tools-revert-legacy__body" data-figma-node="672:8738">
					{ copy.body }
				</p>

				{ rollback.can_full_revert && rollback.expires_at && (
					<p className="ps-v2-tools-revert-legacy__backup">
						{ ( copy.backup_until || 'A full settings backup is available until %s UTC.' ).replace(
							'%s',
							rollback.expires_at
						) }
					</p>
				) }

				<div className="ps-v2-tools-revert-legacy__actions" data-figma-node="1527:19662">
					<button
						type="button"
						className="ps-v2-tools-revert-legacy__btn ps-v2-tools-revert-legacy__btn--outline"
						disabled={ revertMutation.isPending }
						onClick={ handleRevert }
						data-figma-node="1527:19663"
					>
						{ revertMutation.isPending
							? copy.reverting || 'Reverting…'
							: copy.revert_button || 'Revert' }
					</button>
					<button
						type="button"
						className="ps-v2-tools-revert-legacy__btn ps-v2-tools-revert-legacy__btn--primary"
						disabled={ acknowledgeMutation.isPending }
						onClick={ handleAcknowledge }
						data-figma-node="1527:19666"
					>
						{ acknowledgeMutation.isPending
							? copy.acknowledging || 'Saving…'
							: copy.acknowledge_button || 'Acknowledge the migration' }
					</button>
				</div>
			</div>
		</div>
	);
};

export default RevertLegacyPanel;