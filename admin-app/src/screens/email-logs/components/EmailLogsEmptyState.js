const EMPTY_LOG_BENEFITS = [
	'Track email delivery status, recipients, subjects, and timestamps.',
	'View email details and message transcripts.',
	'Identify failed emails and check error messages.',
	'Resend failed emails directly from the email logs',
	'Track email opens and see whether recipients have opened your emails.',
];

const EmailLogsEmptyState = ( { filtered } ) => {
	if ( filtered ) {
		return (
			<div className="ps-el-empty ps-el-empty--filtered" data-figma-node="672:6333">
				<h3 className="ps-el-empty__title">No emails match your filters</h3>
				<p className="ps-el-empty__lead">
					Try clearing filters or set the date range to <strong>All time</strong>.
				</p>
			</div>
		);
	}

	return (
		<div className="ps-el-empty-card" data-figma-node="1055:28895">
			<div className="ps-el-empty-card__visual" aria-hidden="true" data-figma-node="1061:43221" />
			<div className="ps-el-empty-card__body" data-figma-node="1061:43230">
				<div className="ps-el-empty-card__intro" data-figma-node="1061:43231">
					<h2 className="ps-el-empty-card__title" data-figma-node="1061:43232">
						Your Email Logs Will Appear Here!
					</h2>
					<p className="ps-el-empty-card__lead" data-figma-node="1061:43233">
						Looks like you haven&apos;t sent any emails through Post SMTP yet. Once your website
						starts sending emails, you&apos;ll find its delivery details right here.
					</p>
				</div>
				<ul className="ps-el-empty-card__list" data-figma-node="1061:43234">
					{ EMPTY_LOG_BENEFITS.map( ( line ) => (
						<li key={ line }>{ line }</li>
					) ) }
				</ul>
			</div>
		</div>
	);
};

export default EmailLogsEmptyState;