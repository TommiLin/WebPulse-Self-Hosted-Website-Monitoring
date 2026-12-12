CREATE TABLE IF NOT EXISTS monitor_access_scopes (
    user_id INTEGER NOT NULL, organization_id INTEGER NOT NULL,
    PRIMARY KEY (user_id, organization_id),
    FOREIGN KEY (user_id, organization_id) REFERENCES memberships(user_id, organization_id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS monitor_access_grants (
    user_id INTEGER NOT NULL, organization_id INTEGER NOT NULL, monitor_id INTEGER NOT NULL,
    permission TEXT NOT NULL CHECK(permission IN ('view','manage')),
    PRIMARY KEY (user_id, organization_id, monitor_id),
    FOREIGN KEY (user_id, organization_id) REFERENCES monitor_access_scopes(user_id, organization_id) ON DELETE CASCADE,
    FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
);
