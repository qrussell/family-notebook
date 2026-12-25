/**
 * People and due dates of Board cards and Checklist items: the workspace's members
 * for a person picker, and short date texts (from Professional Notebook).
 */
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

export const shortDate = (day) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(day || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) : '';
};

// Fetched once per workspace.
const memberCache = {};

/** Members a person can be picked from. Pass no workspace to skip loading them. */
export const useMembers = (workspaceId) => {
    const [members, setMembers] = useState(memberCache[workspaceId] || []);
    useEffect(() => {
        if (!workspaceId) return;
        if (memberCache[workspaceId]) { setMembers(memberCache[workspaceId]); return; }
        apiFetch({ path: `/family-notebook/v1/workspaces/${workspaceId}/card` })
            .then((c) => { memberCache[workspaceId] = c.members || []; setMembers(memberCache[workspaceId]); })
            .catch(() => {});
    }, [workspaceId]);
    return members;
};

export const memberName = (members, id) => {
    const m = id ? members.find(x => Number(x.id) === Number(id)) : null;
    return m ? m.name : '';
};
