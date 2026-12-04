// User roles (App\Models\User::ROLES): labels and tag colours for the dashboard.
const ROLE_LABELS = {
    customer: 'Customer',
    admin: 'Admin',
    platform_admin: 'Platform admin',
};

export function roleLabel(role) {
    return ROLE_LABELS[role] ?? role;
}

export function roleSeverity(role) {
    if (role === 'platform_admin') return 'contrast';
    if (role === 'admin') return 'danger';
    return 'info';
}

/** Select options for the roles the server lets the current admin assign. */
export function roleOptions(roles) {
    return roles.map(role => ({ label: roleLabel(role), value: role }));
}
