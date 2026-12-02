using HappyCity.Application.Portal;
using HappyCity.Domain;
using Microsoft.EntityFrameworkCore;
using Npgsql;

namespace HappyCity.Infrastructure.Portal;

public sealed class PostgresBusinessPortalRepository(HappyCityPortalDbContext db) : IBusinessPortalRepository
{
    public async Task<BusinessSubmission> CreateSubmissionAsync(BusinessSubmission submission, CancellationToken cancellationToken = default)
    {
        db.BusinessSubmissions.Add(submission);
        await db.SaveChangesAsync(cancellationToken);
        return submission;
    }

    public async Task<IReadOnlyList<BusinessSubmission>> GetSubmissionsForUserAsync(Guid userId, string citySlug, CancellationToken cancellationToken = default) =>
        await db.BusinessSubmissions.AsNoTracking()
            .Where(x => x.SubmittedByUserId == userId && x.CitySlug == citySlug)
            .OrderByDescending(x => x.CreatedUtc)
            .ToArrayAsync(cancellationToken);

    public async Task<IReadOnlyList<BusinessSubmission>> GetPendingSubmissionsAsync(string citySlug, CancellationToken cancellationToken = default) =>
        await db.BusinessSubmissions.AsNoTracking()
            .Where(x => x.CitySlug == citySlug && x.Status == PortalStatuses.Pending)
            .OrderBy(x => x.CreatedUtc)
            .ToArrayAsync(cancellationToken);

    public Task<BusinessSubmission?> FindSubmissionAsync(Guid id, CancellationToken cancellationToken = default) =>
        db.BusinessSubmissions.AsNoTracking().SingleOrDefaultAsync(x => x.Id == id, cancellationToken);

    public async Task<bool> WithdrawSubmissionAsync(Guid id, Guid ownerUserId, CancellationToken cancellationToken = default)
    {
        var entity = await db.BusinessSubmissions
            .SingleOrDefaultAsync(x => x.Id == id && x.SubmittedByUserId == ownerUserId && x.Status == PortalStatuses.Pending, cancellationToken);
        if (entity is null)
            return false;

        entity.Status = PortalStatuses.Withdrawn;
        entity.UpdatedUtc = DateTimeOffset.UtcNow;
        await db.SaveChangesAsync(cancellationToken);
        return true;
    }

    public async Task<BusinessSubmission?> ModerateSubmissionAsync(Guid id, string newStatus, Guid moderatorUserId, string? moderatorNote, string? publishedSlug, CancellationToken cancellationToken = default)
    {
        var entity = await db.BusinessSubmissions
            .SingleOrDefaultAsync(x => x.Id == id && x.Status == PortalStatuses.Pending, cancellationToken);
        if (entity is null)
            return null;

        var now = DateTimeOffset.UtcNow;
        entity.Status = newStatus;
        entity.ModeratedByUserId = moderatorUserId;
        entity.ModeratorNote = string.IsNullOrWhiteSpace(moderatorNote) ? null : moderatorNote.Trim();
        entity.PublishedSlug = publishedSlug;
        entity.ModeratedUtc = now;
        entity.UpdatedUtc = now;
        await db.SaveChangesAsync(cancellationToken);
        return entity;
    }

    public async Task<BusinessClaim> CreateClaimAsync(BusinessClaim claim, CancellationToken cancellationToken = default)
    {
        db.BusinessClaims.Add(claim);
        await db.SaveChangesAsync(cancellationToken);
        return claim;
    }

    public async Task<IReadOnlyList<BusinessClaim>> GetClaimsForUserAsync(Guid userId, string citySlug, CancellationToken cancellationToken = default) =>
        await db.BusinessClaims.AsNoTracking()
            .Where(x => x.ClaimedByUserId == userId && x.CitySlug == citySlug)
            .OrderByDescending(x => x.CreatedUtc)
            .ToArrayAsync(cancellationToken);

    public async Task<IReadOnlyList<BusinessClaim>> GetPendingClaimsAsync(string citySlug, CancellationToken cancellationToken = default) =>
        await db.BusinessClaims.AsNoTracking()
            .Where(x => x.CitySlug == citySlug && x.Status == PortalStatuses.Pending)
            .OrderBy(x => x.CreatedUtc)
            .ToArrayAsync(cancellationToken);

    public async Task<bool> WithdrawClaimAsync(Guid id, Guid ownerUserId, CancellationToken cancellationToken = default)
    {
        var entity = await db.BusinessClaims
            .SingleOrDefaultAsync(x => x.Id == id && x.ClaimedByUserId == ownerUserId && x.Status == PortalStatuses.Pending, cancellationToken);
        if (entity is null)
            return false;

        entity.Status = PortalStatuses.Withdrawn;
        entity.UpdatedUtc = DateTimeOffset.UtcNow;
        await db.SaveChangesAsync(cancellationToken);
        return true;
    }

    public async Task<BusinessClaim?> ModerateClaimAsync(Guid id, string newStatus, Guid moderatorUserId, string? moderatorNote, CancellationToken cancellationToken = default)
    {
        var entity = await db.BusinessClaims
            .SingleOrDefaultAsync(x => x.Id == id && x.Status == PortalStatuses.Pending, cancellationToken);
        if (entity is null)
            return null;

        var now = DateTimeOffset.UtcNow;
        entity.Status = newStatus;
        entity.ModeratedByUserId = moderatorUserId;
        entity.ModeratorNote = string.IsNullOrWhiteSpace(moderatorNote) ? null : moderatorNote.Trim();
        entity.ModeratedUtc = now;
        entity.UpdatedUtc = now;
        await db.SaveChangesAsync(cancellationToken);
        return entity;
    }
}

public sealed class PostgresCatalogModerationPublisher(string? moderatorConnectionString) : ICatalogModerationPublisher
{
    public async Task<string> PublishApprovedSubmissionAsync(BusinessSubmission submission, CancellationToken cancellationToken = default)
    {
        var baseSlug = PortalSubmissionValidation.ToSafeSlug(submission.Title);
        if (string.IsNullOrWhiteSpace(moderatorConnectionString))
            return baseSlug;

        var verified = RequireModeratorConnection(moderatorConnectionString);
        await using var conn = new NpgsqlConnection(verified);
        await conn.OpenAsync(cancellationToken);

        Guid cityId;
        await using (var cityCmd = new NpgsqlCommand("SELECT id FROM catalog.cities WHERE slug = @slug AND is_active = true LIMIT 1", conn))
        {
            cityCmd.Parameters.AddWithValue("slug", submission.CitySlug);
            var raw = await cityCmd.ExecuteScalarAsync(cancellationToken);
            if (raw is not Guid foundCity)
                throw new InvalidOperationException("Target city not found for publication.");
            cityId = foundCity;
        }

        Guid categoryId;
        await using (var catCmd = new NpgsqlCommand("SELECT id FROM catalog.categories WHERE slug = @slug LIMIT 1", conn))
        {
            catCmd.Parameters.AddWithValue("slug", submission.Category);
            var raw = await catCmd.ExecuteScalarAsync(cancellationToken);
            if (raw is not Guid foundCat)
                throw new InvalidOperationException("Target category not found for publication.");
            categoryId = foundCat;
        }

        var slug = baseSlug;
        await using (var existsCmd = new NpgsqlCommand("SELECT 1 FROM discovery.discovery_entries WHERE city_id = @cityId AND slug = @slug LIMIT 1", conn))
        {
            existsCmd.Parameters.AddWithValue("cityId", cityId);
            existsCmd.Parameters.AddWithValue("slug", slug);
            if (await existsCmd.ExecuteScalarAsync(cancellationToken) is not null)
                slug = $"{baseSlug}-{Guid.NewGuid().ToString("N")[..6]}";
        }

        var finalDescription = submission.Description.Trim();
        if (!string.IsNullOrWhiteSpace(submission.OfficialDomain) && !finalDescription.Contains("Bron:", StringComparison.OrdinalIgnoreCase))
            finalDescription = $"{finalDescription.TrimEnd('.')}. Bron: {submission.OfficialDomain}.";

        var icon = submission.Category switch
        {
            DiscoveryCategories.Food => "♨",
            DiscoveryCategories.Savings => "€",
            DiscoveryCategories.Services => "⌂",
            DiscoveryCategories.Shopping => "◇",
            _ => "☀"
        };

        const string insertSql = """
            INSERT INTO discovery.discovery_entries (id, legacy_id, city_id, category_id, slug, title, description, district, icon, is_published)
            VALUES (@id, NULL, @cityId, @categoryId, @slug, @title, @description, @district, @icon, true)
            """;

        await using var insertCmd = new NpgsqlCommand(insertSql, conn);
        insertCmd.Parameters.AddWithValue("id", Guid.NewGuid());
        insertCmd.Parameters.AddWithValue("cityId", cityId);
        insertCmd.Parameters.AddWithValue("categoryId", categoryId);
        insertCmd.Parameters.AddWithValue("slug", slug);
        insertCmd.Parameters.AddWithValue("title", submission.Title.Trim());
        insertCmd.Parameters.AddWithValue("description", finalDescription);
        insertCmd.Parameters.AddWithValue("district", submission.District.Trim());
        insertCmd.Parameters.AddWithValue("icon", icon);
        await insertCmd.ExecuteNonQueryAsync(cancellationToken);

        return slug;
    }

    public static string RequireModeratorConnection(string? connection)
    {
        var settings = new NpgsqlConnectionStringBuilder(DatabaseConfiguration.RequireVerifiedTls(connection));
        if (settings.Username != "happy_catalog_moderator" || !string.IsNullOrEmpty(settings.Options))
            throw new InvalidOperationException("Catalog publication requires dedicated restricted happy_catalog_moderator role without session overrides.");
        return settings.ConnectionString;
    }
}
