import {getBlocksConfigurationCredit} from '../utils';
import parse from 'html-react-parser';

/** @typedef {import('react')} React */

export const InlineCard = () => {

	const config = getBlocksConfigurationCredit();
	if (config.response_data_3d) {
		const response_data_3d = config.response_data_3d;
		if (Object.keys(response_data_3d).length !== 0) {
			return null;
		}
	}
	const formHtml = config?.form_html || '';
	return (
		<>
			{parse(formHtml)}
		</>
	);
}

export const ThreeDSecure = () => {
	const config = getBlocksConfigurationCredit();
	if (!config.three_d_secure) {
		return null;
	}
	if (config.response_data_3d) {
		const response_data_3d = config.response_data_3d;
		if (Object.keys(response_data_3d).length !== 0) {
			return null;
		}
	}
	const three_d_secure_html = config?.three_d_secure_html || '';
	return (
		<>
			{parse(three_d_secure_html)}
		</>
	);
}

export const ThreeDSecureResponse = () => {
	const config = getBlocksConfigurationCredit();
	if (!config.response_data_3d) {
		return null;
	}
	const response_data_3d = config.response_data_3d;
	if (Object.keys(response_data_3d).length === 0) {
		return null;
	}

	return (
		<>
			<p>Processing 3D Secure authentication</p>
		</>
	);
}
