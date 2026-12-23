import React from 'react';
import { Redirect, useRouteMatch } from 'react-router-dom';

/** Old link: "Del log" is now a button on the console. */
export default () => {
    const match = useRouteMatch();

    return <Redirect to={match.url.replace(/\/log-share\/?$/, '')} />;
};
