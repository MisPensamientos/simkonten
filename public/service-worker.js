self.addEventListener("push", (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = {};
    }
    const title = payload.title || "SIMKONTEN";
    const options = {
        body: payload.message || "",
        data: { url: payload.url || "/admin/notifications" },
        tag: payload.notification_id
            ? `SIMKONTEN-notification-${payload.notification_id}`
            : undefined,
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener("notificationclick", (event) => {
    event.notification.close();
    const target = new URL(
        event.notification.data?.url || "/admin/notifications",
        self.location.origin,
    ).href;

    event.waitUntil(
        clients
            .matchAll({ type: "window", includeUncontrolled: true })
            .then((windows) => {
                const existing = windows.find(
                    (windowClient) => windowClient.url === target,
                );

                return existing ? existing.focus() : clients.openWindow(target);
            }),
    );
});
