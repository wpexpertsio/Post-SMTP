import EmailLogAccordion from './drawer/EmailLogAccordion';
import EmailLogDrawerRecipients from './drawer/EmailLogDrawerRecipients';
import EmailLogStatusBadge from './EmailLogStatusBadge';
import iconDrawerDelete from '../../../assets/email-logs/icon-drawer-delete.svg';
import iconDrawerResend from '../../../assets/email-logs/icon-drawer-resend.svg';

const DetailRow = ( { label, value } ) => (
	<div className="ps-el-drawer__row">
		<span className="ps-el-drawer__row-label">{ label }</span>
		<span className="ps-el-drawer__row-value">{ value || '—' }</span>
	</div>
);

const EmailLogDrawer = ( {
	open,
	log,
	loading,
	onClose,
	onResend,
	onDelete,
	resendBusy,
	deleteBusy,
	settings,
} ) => {
	if ( ! open ) {
		return null;
	}

	const showAttachments = Boolean( log?.attachments?.length );
	const mailerLabel =
		log?.mailer_label ||
		( log?.mailer && log.mailer !== 'default' ? log.mailer : 'Default (PHP mail)' );

	return (
		<div className="ps-el-drawer-backdrop" role="presentation" onClick={ onClose }>
			<aside
				className="ps-el-drawer"
				role="dialog"
				aria-modal="true"
				aria-label="Email log details"
				data-figma-node="1007:24674"
				onClick={ ( e ) => e.stopPropagation() }
			>
				<header className="ps-el-drawer__header" data-figma-node="1007:24675">
					<button
						type="button"
						className="ps-el-drawer__close"
						onClick={ onClose }
						aria-label="Close"
					>
						×
					</button>
					{ loading || ! log ? (
						<p className="ps-el-drawer__loading">Loading…</p>
					) : (
						<div className="ps-el-drawer__header-inner">
							<div className="ps-el-drawer__header-copy">
								<h2 className="ps-el-drawer__subject">{ log.subject || '(no subject)' }</h2>
								<div className="ps-el-drawer__header-meta">
									<span className="ps-el-drawer__sent">{ log.sent_at_display }</span>
									<EmailLogStatusBadge status={ log.status } />
								</div>
							</div>
							<div className="ps-el-drawer__header-actions">
								<button
									type="button"
									className="ps-el-drawer__action ps-el-drawer__action--resend"
									disabled={ ! log.resend_available || resendBusy }
									onClick={ () => onResend( log.id ) }
								>
									<img src={ iconDrawerResend } alt="" width="12" height="15" aria-hidden="true" />
									Resend
								</button>
								<button
									type="button"
									className="ps-el-drawer__action ps-el-drawer__action--delete"
									onClick={ () => onDelete( log.id ) }
									disabled={ deleteBusy }
								>
									<img src={ iconDrawerDelete } alt="" width="13" height="15" aria-hidden="true" />
									Delete
								</button>
							</div>
						</div>
					) }
				</header>
				{ ! loading && log && (
					<div className="ps-el-drawer__body">
						<EmailLogAccordion title="Email Details" defaultOpen figmaNode="1007:24695">
							<div className="ps-el-drawer__rows">
								<DetailRow label="From" value={ log.from } />
								<DetailRow label="Subject" value={ log.subject } />
								<DetailRow label="Mailer" value={ mailerLabel } />
								<DetailRow label="Sent" value={ log.sent_at_display } />
								<DetailRow label="Message ID" value={ log.message_id } />
								{ settings?.show_opened_column && (
									<DetailRow
										label="Opened"
										value={ log.opened ? 'Yes' : 'No' }
									/>
								) }
								{ log.initiator?.source && (
									<DetailRow label="Initiator" value={ log.initiator.source } />
								) }
								{ log.initiator?.file && (
									<DetailRow label="Source file" value={ log.initiator.file } />
								) }
								{ log.initiator?.line && (
									<DetailRow label="Source line" value={ log.initiator.line } />
								) }
							</div>
						</EmailLogAccordion>
						<EmailLogAccordion title="Recipients" figmaNode="1007:24696">
							<EmailLogDrawerRecipients to={ log.to } cc={ log.cc } bcc={ log.bcc } />
						</EmailLogAccordion>
						<EmailLogAccordion title="Headers" figmaNode="1007:24697">
							<pre className="ps-el-drawer__mono-box">{ log.headers || '—' }</pre>
						</EmailLogAccordion>
						<EmailLogAccordion title="SMTP Transcript" figmaNode="1007:24699">
							<pre className="ps-el-drawer__mono-box ps-el-drawer__mono-box--transcript">
								{ log.transcript || '—' }
							</pre>
						</EmailLogAccordion>
						<EmailLogAccordion title="Server Response" figmaNode="1007:24700">
							<div className="ps-el-drawer__mono-box ps-el-drawer__mono-box--plain">
								{ log.server_response || '—' }
							</div>
						</EmailLogAccordion>
						{ showAttachments && (
							<EmailLogAccordion title="Attachments">
								<ul className="ps-el-drawer__attachments">
									{ log.attachments.map( ( file, index ) => {
										const name =
											file?.name || ( typeof file === 'string' ? file : `Attachment ${ index + 1 }` );
										const url = file?.url;
										return (
											<li key={ index }>
												{ url ? (
													<a href={ url } download target="_blank" rel="noopener noreferrer">
														{ name }
													</a>
												) : (
													name
												) }
											</li>
										);
									} ) }
								</ul>
							</EmailLogAccordion>
						) }
						<EmailLogAccordion title="Email Preview" defaultOpen figmaNode="1007:24701">
							{ log.preview_available ? (
								<div className="ps-el-drawer__preview-wrap">
									<iframe
										className="ps-el-drawer__preview-frame"
										title="Email preview"
										sandbox=""
										srcDoc={ log.preview_html }
									/>
								</div>
							) : (
								<p className="ps-el-drawer__preview-empty">
									Preview not available — message body was not stored.
								</p>
							) }
						</EmailLogAccordion>
					</div>
				) }
			</aside>
		</div>
	);
};

export default EmailLogDrawer;