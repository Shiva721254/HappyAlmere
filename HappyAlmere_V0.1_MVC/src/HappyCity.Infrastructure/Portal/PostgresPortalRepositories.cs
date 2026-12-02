using HappyCity.Application.Portal;
using HappyCity.Domain;
using Microsoft.EntityFrameworkCore;

namespace HappyCity.Infrastructure.Portal;

public sealed class PostgresFavoriteRepository(HappyCityPortalDbContext db) : IFavoriteRepository
{
    public async Task<IReadOnlyList<string>> GetSlugsForUserAsync(Guid userId, string citySlug, CancellationToken cancellationToken = default) =>
        await db.UserFavorites.AsNoTracking()
            .Where(x => x.UserId == userId && x.CitySlug == citySlug)
            .OrderByDescending(x => x.CreatedUtc)
            .Select(x => x.EntrySlug)
            .ToArrayAsync(cancellationToken);

    public Task<bool> IsFavoriteAsync(Guid userId, string citySlug, string entrySlug, CancellationToken cancellationToken = default) =>
        db.UserFavorites.AsNoTracking()
            .AnyAsync(x => x.UserId == userId && x.CitySlug == citySlug && x.EntrySlug == entrySlug, cancellationToken);

    public async Task<bool> ToggleAsync(Guid userId, string citySlug, string entrySlug, CancellationToken cancellationToken = default)
    {
        var existing = await db.UserFavorites
            .SingleOrDefaultAsync(x => x.UserId == userId && x.CitySlug == citySlug && x.EntrySlug == entrySlug, cancellationToken);

        if (existing is not null)
        {
            db.UserFavorites.Remove(existing);
            await db.SaveChangesAsync(cancellationToken);
            return false;
        }

        db.UserFavorites.Add(new UserFavorite
        {
            Id = Guid.NewGuid(),
            UserId = userId,
            CitySlug = citySlug,
            EntrySlug = entrySlug,
            CreatedUtc = DateTimeOffset.UtcNow
        });
        await db.SaveChangesAsync(cancellationToken);
        return true;
    }

    public async Task DeleteAllForUserAsync(Guid userId, CancellationToken cancellationToken = default)
    {
        var items = await db.UserFavorites
            .Where(x => x.UserId == userId)
            .ToListAsync(cancellationToken);
        if (items.Count == 0)
            return;

        db.UserFavorites.RemoveRange(items);
        await db.SaveChangesAsync(cancellationToken);
    }
}

public sealed class PostgresPortalAuditRepository(HappyCityPortalDbContext db) : IPortalAuditRepository
{
    public async Task RecordAsync(Guid? actorUserId, string action, string targetType, string targetId, string summary, CancellationToken cancellationToken = default)
    {
        db.AuditEvents.Add(new PortalAuditEvent
        {
            Id = Guid.NewGuid(),
            ActorUserId = actorUserId,
            Action = Truncate(action, 80),
            TargetType = Truncate(targetType, 60),
            TargetId = Truncate(targetId, 120),
            Summary = Truncate(summary, 400),
            CreatedUtc = DateTimeOffset.UtcNow
        });
        await db.SaveChangesAsync(cancellationToken);
    }

    public async Task<IReadOnlyList<PortalAuditEvent>> GetRecentAsync(int limit = 50, CancellationToken cancellationToken = default) =>
        await db.AuditEvents.AsNoTracking()
            .OrderByDescending(x => x.CreatedUtc)
            .Take(Math.Clamp(limit, 1, 200))
            .ToArrayAsync(cancellationToken);

    private static string Truncate(string value, int maxLength) =>
        value.Length <= maxLength ? value : value[..maxLength];
}
