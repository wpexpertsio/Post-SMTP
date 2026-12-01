import { useEffect, useState } from '@wordpress/element';
import { Link } from 'react-router-dom';
import iconExternalLink from '../../../assets/dashboard/connections/helper/icon-external-link.svg';
import iconEmailLogs from '../../../assets/settings/nav-email-logs.svg';
import iconAutoRetry from '../../../assets/settings/icon-auto-retry.svg';
import iconEmailLogsProStack from '../../../assets/settings/icon-email-logs-pro-stack.svg';
import iconEmailLogsProCheck from '../../../assets/settings/icon-email-logs-pro-check.svg';
import iconUpgradeArrow from '../../../assets/help-docs/icon-upgrade-arrow.svg';
import { getAdminConfig, getAdminUrls } from '../../../config/admin';
import { proCrownIcon } from '../../dashboard/components/v2/gmailBarAssets';
import FormNotice from '../../connections/components/FormNotice';
import useSettingsEmailLogs from '../hooks/useSettingsEmailLogs';
import EmailLogsExportSection from './EmailLogsExportSection';
import SettingsSectionCard from './SettingsSectionCard';
import SettingsSectionHeader from './SettingsSectionHeader';
import SettingsSelectField from './SettingsSelectField';
import SettingsToggleRow from './SettingsToggleRow';

const PRO_LOG_FEATURES_LEFT = [
	'Save Email Attachments',
	'Advanced Email Filters',
	'Track Email Opens',
];

const PRO_LOG_FEATURES_RIGHT = [
	'Automatically Delete Old Logs',
	'Export Email Logs',
	'Resend Emails in Bulk',
];

const SectionIcon = ( { src, white = false } ) => (
	<span
		className={
			white
				? 'ps-v2-settings-section-head__icon-box ps-v2-settings-section-head__icon-box--lg ps-v2-settings-section-head__icon-box--white'
				: 'ps-v2-settings-section-head__icon-box ps-v2-settings-section-head__icon-box--lg'
		}
	>
		<img src={ src } alt="" width="24" height="24" />
	</span>
);

const EmailLogsSettingsPanel = () => {
	const config = getAdminConfig();
	const urls = getAdminUrls();
	const { query, saveMutation } = useSettingsEmailLogs();
	const [ form, setForm ] = useState( null );
	const [ notice, setNotice ] = useState( null );

	useEffect( () => {
		if ( query.data?.values ) {
			setForm( ( prev ) => ( prev ? prev : { ...query.data.values } ) );
		}
	}, [ query.data ] );

	const patch = ( key, value ) => {
		setForm( ( prev ) => ( { ...prev, [ key ]: value } ) );
	};

	const handleSave = async () => {
		setNotice( null );
		const proLocked = query.data?.pro_features_locked ?? ! ( query.data?.is_pro ?? config.isPro );

		const body = {
			logging_enabled: form.logging_enabled,
			save_message_body: form.save_message_body,
			max_log_entries: form.max_log_entries,
			transcript_size_kb: form.transcript_size_kb,
			auto_retry_enabled: form.auto_retry_enabled,
			auto_retry_max_attempts: form.auto_retry_max_attempts,
		};

		if ( ! proLocked ) {
			body.save_attachments = form.save_attachments;
			body.advanced_log_filter = form.advanced_log_filter;
			body.delete_logs_days = form.delete_logs_days;
		}

		try {
			const result = await saveMutation.mutateAsync( body );
			if ( result?.values ) {
				setForm( ( prev ) => ( { ...prev, ...result.values } ) );
			}
			setNotice( { type: 'success', message: result?.message || 'Settings saved.' } );
		} catch ( err ) {
			setNotice( {
				type: 'error',
				message: err?.message || 'Could not save settings.',
			} );
		}
	};

	if ( query.isLoading || ! form ) {
		return <p className="ps-v2-settings-loading">Loading settings…</p>;
	}

	if ( query.isError ) {
		return <p className="ps-v2-settings-loading">Could not load settings.</p>;
	}

	const maxChoices = query.data?.max_entries_choices || [];
	const transcriptChoices = query.data?.transcript_choices || [];
	const retryChoices = query.data?.retry_attempt_choices || [];
	const deleteLogsChoices = query.data?.delete_logs_choices || [];
	const exportDurations = query.data?.export_duration_choices || [];
	const exportColumns = query.data?.export_columns || [];

	const isPro = query.data?.is_pro ?? config.isPro;
	const loggingAllowed = query.data?.logging_allowed !== false;
	const proLocked = query.data?.pro_features_locked ?? ! isPro;

	return (
		<div className="ps-v2-settings-email-logs" data-figma-node="486:6167">
			{ notice && (
				<FormNotice
					type={ notice.type }
					message={ notice.message }
					onDismiss={ () => setNotice( null ) }
				/>
			) }

			<div className="ps-v2-settings-email-logs__block" data-figma-node="486:6168">
				<div className="ps-v2-settings-page-head" data-figma-node="486:6169">
					<SettingsSectionHeader
						icon={ <SectionIcon src={ iconEmailLogs } /> }
						title="Email Log"
						description="Save a copy of every email your site sends."
						figmaNode="486:6173"
					/>
					<Link to="/email-logs" className="ps-v2-settings-view-log" data-figma-node="529:4616">
						<span>View email log</span>
						<img src={ iconExternalLink } alt="" width="13" height="13" />
					</Link>
				</div>

				<SettingsSectionCard figmaNode="672:7652" className="ps-v2-settings-section--flat">
					<SettingsToggleRow
						id="logging-enabled"
						label="Enable email logging"
						checked={ form.logging_enabled }
						disabled={ ! loggingAllowed }
						onChange={ ( v ) => patch( 'logging_enabled', v ) }
					/>
					<SettingsToggleRow
						id="save-message-body"
						label="Save message body (needed for resend and preview)"
						checked={ form.save_message_body }
						onChange={ ( v ) => patch( 'save_message_body', v ) }
					/>
					{ ! proLocked && (
						<>
							<SettingsToggleRow
								id="save-attachments"
								label="Save attachments"
								description="Keep files sent with each email"
								checked={ form.save_attachments }
								onChange={ ( v ) => patch( 'save_attachments', v ) }
							/>
							<SettingsToggleRow
								id="advanced-log-filter"
								label="Advance log filter"
								description="Record which plugin initiated each email and enable the Source filter on Email Logs."
								checked={ form.advanced_log_filter }
								onChange={ ( v ) => patch( 'advanced_log_filter', v ) }
							/>
						</>
					) }
					<SettingsSelectField
						label="Maximum log entries"
						hint="Older entries are removed automatically."
						value={ form.max_log_entries }
						options={ maxChoices }
						onChange={ ( v ) => patch( 'max_log_entries', parseInt( v, 10 ) ) }
					/>
					<SettingsSelectField
						label="Maximum Transcript Size"
						hint="How much detail to keep per email."
						value={ form.transcript_size_kb }
						options={ transcriptChoices }
						onChange={ ( v ) => patch( 'transcript_size_kb', parseInt( v, 10 ) ) }
					/>
					{ ! proLocked && (
						<SettingsSelectField
							label="Delete logs after days"
							hint="How long to keep each entry."
							value={ form.delete_logs_days ?? 0 }
							options={ deleteLogsChoices }
							onChange={ ( v ) => patch( 'delete_logs_days', parseInt( v, 10 ) ) }
						/>
					) }
				</SettingsSectionCard>
			</div>

			<div className="ps-v2-settings-email-logs__block" data-figma-node="529:4625">
				<SettingsSectionHeader
					icon={ <SectionIcon src={ iconAutoRetry } /> }
					title="Auto Retry"
					description="Try failed emails again automatically."
					figmaNode="529:4631"
				/>
				<SettingsSectionCard figmaNode="529:4633" className="ps-v2-settings-section--flat">
					<SettingsToggleRow
						id="auto-retry-enabled"
						label="Enable auto-retry for failed emails"
						checked={ form.auto_retry_enabled }
						onChange={ ( v ) => patch( 'auto_retry_enabled', v ) }
					/>
					<SettingsSelectField
						label="Maximum Retry Attempts"
						hint="Attempts before the email is marked Failed. Default is 5."
						value={ form.auto_retry_max_attempts }
						options={ retryChoices }
						disabled={ ! form.auto_retry_enabled }
						onChange={ ( v ) => patch( 'auto_retry_max_attempts', parseInt( v, 10 ) ) }
					/>
				</SettingsSectionCard>
			</div>

			{ ! proLocked && (
				<div className="ps-v2-settings-email-logs__block" data-figma-node="486:6216">
					<SettingsSectionHeader
						icon={ <SectionIcon src={ iconEmailLogs } white /> }
						title="Export logs"
						description="Download the email log entries you need."
						figmaNode="486:6224"
					/>
					<SettingsSectionCard figmaNode="486:6226" className="ps-v2-settings-section--flat">
						<EmailLogsExportSection
							durationChoices={ exportDurations }
							columnDefs={ exportColumns }
						/>
					</SettingsSectionCard>
				</div>
			) }

			{ ! isPro && (
				<section className="ps-v2-settings-log-pro" data-figma-node="1065:43488">
					<header className="ps-v2-settings-log-pro__head" data-figma-node="1065:43489">
						<span className="ps-v2-settings-section-head__icon-box ps-v2-settings-section-head__icon-box--lg ps-v2-settings-section-head__icon-box--white ps-v2-settings-log-pro__head-icon">
							<img src={ iconEmailLogsProStack } alt="" width="21" height="23" />
						</span>
						<div className="ps-v2-settings-log-pro__title-row">
							<h2 className="ps-v2-settings-section-head__title ps-v2-settings-log-pro__title">
								Unlock Advanced Email Logging Features
							</h2>
							<span className="ps-v2-mailer-pro-tag">
								<img src={ proCrownIcon } alt="" width="11" height="9" />
								PRO
							</span>
						</div>
					</header>

					<SettingsSectionCard
						figmaNode="1065:43502"
						className="ps-v2-settings-section--flat ps-v2-settings-log-pro__card"
					>
						<p className="ps-v2-settings-log-pro__lead">
							Get more control over your email logs with these powerful Pro features:
						</p>
						<div className="ps-v2-settings-log-pro__features" data-figma-node="1065:43504">
							<ul className="ps-v2-settings-log-pro__features-col">
								{ PRO_LOG_FEATURES_LEFT.map( ( label ) => (
									<li key={ label }>
										<img
											src={ iconEmailLogsProCheck }
											alt=""
											width="14"
											height="14"
											aria-hidden="true"
										/>
										<span>{ label }</span>
									</li>
								) ) }
							</ul>
							<ul className="ps-v2-settings-log-pro__features-col">
								{ PRO_LOG_FEATURES_RIGHT.map( ( label ) => (
									<li key={ label }>
										<img
											src={ iconEmailLogsProCheck }
											alt=""
											width="14"
											height="14"
											aria-hidden="true"
										/>
										<span>{ label }</span>
									</li>
								) ) }
							</ul>
						</div>
					</SettingsSectionCard>

					<div className="ps-v2-settings-log-pro__cta-wrap" data-figma-node="672:7779">
						<a
							href={ urls.pro }
							className="ps-v2-reports-cta"
							target="_blank"
							rel="noreferrer"
						>
							Upgrade to Pro
							<img src={ iconUpgradeArrow } alt="" width="14" height="10" />
						</a>
					</div>
				</section>
			) }

			<div className="ps-v2-settings-save-wrap" data-figma-node="486:6237">
				<button
					type="button"
					className="ps-v2-settings-save"
					onClick={ handleSave }
					disabled={ saveMutation.isPending }
				>
					{ saveMutation.isPending ? 'Saving…' : 'Save Changes' }
				</button>
			</div>
		</div>
	);
};

export default EmailLogsSettingsPanel;
