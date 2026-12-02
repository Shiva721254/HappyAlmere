using HappyCity.Application.Portal;
using Microsoft.EntityFrameworkCore;
using Microsoft.Extensions.Configuration;
using Microsoft.Extensions.DependencyInjection;

namespace HappyCity.Infrastructure.Portal;

public static class PortalServiceRegistration
{
    public static IServiceCollection AddPortalPersistence(this IServiceCollection services, IConfiguration configuration)
    {
        if (!configuration.GetValue<bool>("AccountsPortal:Enabled"))
            return services;

        if (!configuration.GetValue<bool>("IdentityFoundation:Enabled"))
            throw new InvalidOperationException("AccountsPortal requires IdentityFoundation:Enabled=true.");

        var connection = PortalConfiguration.RequireRuntimeConnection(
            configuration.GetConnectionString("HappyCityPortal"));

        services.AddDbContext<HappyCityPortalDbContext>(options => options
            .UseNpgsql(connection, postgres => postgres.MigrationsHistoryTable("__EFMigrationsHistory", "portal")));
        services.AddScoped<IFavoriteRepository, PostgresFavoriteRepository>();
        services.AddScoped<IPortalAuditRepository, PostgresPortalAuditRepository>();
        return services;
    }
}
