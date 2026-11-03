import React from 'react';

const { Wrapper } = window.kirki.molecules;

const CustomSettings = () => <Wrapper>{window.wp.i18n.__('Hello world', 'kirki')}</Wrapper>;

export default CustomSettings;
