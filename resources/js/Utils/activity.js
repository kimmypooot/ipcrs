// What each audit-log action reads as. An unknown action shows as it is stored.
const labels = {
    login: 'Signed in',
    logout: 'Signed out',
    'ticket.created': 'Filed a request',
    'ticket.received': 'Received a request',
    'ticket.work_order_saved': 'Saved a work order',
    'ticket.completed': 'Marked a request completed',
    'ticket.closed': 'Closed a request',
    'ticket.cancelled': 'Cancelled a request',
    'ticket.priority': 'Changed a request’s priority',
    'ticket.assigned': 'Assigned a request',
    'ticket.signatories': 'Set who signs a request’s form',
    'ticket.feedback': 'Left feedback on a request',
    'signatories.default': 'Changed the default signatories',
};

export const describeAction = (action) => labels[action] ?? action;
