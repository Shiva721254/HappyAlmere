using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Design;

namespace HappyCity.Infrastructure.Portal;

public sealed class HappyCityPortalDbContextFactory : IDesignTimeDbContextFactory<HappyCityPortalDbContext>
{
    public HappyCityPortalDbContext CreateDbContext(string[] args)
    {
        var connection = DatabaseConfiguration.RequireVerifiedTls(
            Environment.GetEnvironmentVariable("HAPPYCITY_PORTAL_MIGRATION_CONNECTION"));
        var options = new DbContextOptionsBuilder<HappyCityPortalDbContext>()
            .UseNpgsql(connection, npgsql => npgsql.MigrationsHistoryTable("__EFMigrationsHistory", "portal"))
            .Options;
        return new HappyCityPortalDbContext(options);
    }
}
