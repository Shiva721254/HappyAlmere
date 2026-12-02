using Npgsql;

namespace HappyCity.Infrastructure.Portal;

public static class PortalConfiguration
{
    public static string RequireRuntimeConnection(string? connection)
    {
        var settings = new NpgsqlConnectionStringBuilder(DatabaseConfiguration.RequireVerifiedTls(connection));
        if (settings.Username != "happy_portal_app" || !string.IsNullOrEmpty(settings.Options))
            throw new InvalidOperationException("Portal requires its dedicated restricted happy_portal_app runtime role without session overrides.");
        return settings.ConnectionString;
    }
}
