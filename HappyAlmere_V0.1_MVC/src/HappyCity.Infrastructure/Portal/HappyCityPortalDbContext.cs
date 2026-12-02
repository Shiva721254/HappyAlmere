using HappyCity.Domain;
using Microsoft.EntityFrameworkCore;

namespace HappyCity.Infrastructure.Portal;

public sealed class HappyCityPortalDbContext(DbContextOptions<HappyCityPortalDbContext> options) : DbContext(options)
{
    public DbSet<UserFavorite> UserFavorites => Set<UserFavorite>();
    public DbSet<BusinessSubmission> BusinessSubmissions => Set<BusinessSubmission>();
    public DbSet<BusinessClaim> BusinessClaims => Set<BusinessClaim>();
    public DbSet<PortalAuditEvent> AuditEvents => Set<PortalAuditEvent>();

    protected override void OnModelCreating(ModelBuilder builder)
    {
        builder.HasDefaultSchema("portal");

        builder.Entity<UserFavorite>(entity =>
        {
            entity.ToTable("user_favorites", table =>
            {
                table.HasCheckConstraint("ck_user_favorites_city_slug", "length(btrim(city_slug)) > 0");
                table.HasCheckConstraint("ck_user_favorites_entry_slug", "length(btrim(entry_slug)) > 0");
            });
            entity.HasKey(x => x.Id).HasName("pk_user_favorites");
            entity.Property(x => x.Id).HasColumnName("id").ValueGeneratedNever();
            entity.Property(x => x.UserId).HasColumnName("user_id").IsRequired();
            entity.Property(x => x.CitySlug).HasColumnName("city_slug").HasMaxLength(64).IsRequired();
            entity.Property(x => x.EntrySlug).HasColumnName("entry_slug").HasMaxLength(120).IsRequired();
            entity.Property(x => x.CreatedUtc).HasColumnName("created_utc").IsRequired();
            entity.HasIndex(x => new { x.UserId, x.CitySlug, x.EntrySlug })
                .HasDatabaseName("ux_user_favorites_user_city_entry")
                .IsUnique();
            entity.HasIndex(x => new { x.UserId, x.CitySlug })
                .HasDatabaseName("ix_user_favorites_user_city");
        });

        builder.Entity<BusinessSubmission>(entity =>
        {
            entity.ToTable("business_submissions", table =>
            {
                table.HasCheckConstraint("ck_business_submissions_status", "status IN ('pending','approved','rejected','withdrawn')");
                table.HasCheckConstraint("ck_business_submissions_title", "length(btrim(title)) > 0");
            });
            entity.HasKey(x => x.Id).HasName("pk_business_submissions");
            entity.Property(x => x.Id).HasColumnName("id").ValueGeneratedNever();
            entity.Property(x => x.SubmittedByUserId).HasColumnName("submitted_by_user_id").IsRequired();
            entity.Property(x => x.CitySlug).HasColumnName("city_slug").HasMaxLength(64).IsRequired();
            entity.Property(x => x.Title).HasColumnName("title").HasMaxLength(120).IsRequired();
            entity.Property(x => x.Category).HasColumnName("category").HasMaxLength(40).IsRequired();
            entity.Property(x => x.District).HasColumnName("district").HasMaxLength(60).IsRequired();
            entity.Property(x => x.Description).HasColumnName("description").HasMaxLength(600).IsRequired();
            entity.Property(x => x.OfficialDomain).HasColumnName("official_domain").HasMaxLength(100);
            entity.Property(x => x.ContactNote).HasColumnName("contact_note").HasMaxLength(300);
            entity.Property(x => x.Status).HasColumnName("status").HasMaxLength(20).IsRequired();
            entity.Property(x => x.ModeratorNote).HasColumnName("moderator_note").HasMaxLength(400);
            entity.Property(x => x.ModeratedByUserId).HasColumnName("moderated_by_user_id");
            entity.Property(x => x.CreatedUtc).HasColumnName("created_utc").IsRequired();
            entity.Property(x => x.UpdatedUtc).HasColumnName("updated_utc").IsRequired();
            entity.Property(x => x.ModeratedUtc).HasColumnName("moderated_utc");
            entity.Property(x => x.PublishedSlug).HasColumnName("published_slug").HasMaxLength(120);
            entity.HasIndex(x => x.SubmittedByUserId).HasDatabaseName("ix_business_submissions_user");
            entity.HasIndex(x => new { x.CitySlug, x.Status }).HasDatabaseName("ix_business_submissions_city_status");
        });

        builder.Entity<BusinessClaim>(entity =>
        {
            entity.ToTable("business_claims", table =>
            {
                table.HasCheckConstraint("ck_business_claims_status", "status IN ('pending','approved','rejected','withdrawn')");
                table.HasCheckConstraint("ck_business_claims_entry_slug", "length(btrim(entry_slug)) > 0");
            });
            entity.HasKey(x => x.Id).HasName("pk_business_claims");
            entity.Property(x => x.Id).HasColumnName("id").ValueGeneratedNever();
            entity.Property(x => x.ClaimedByUserId).HasColumnName("claimed_by_user_id").IsRequired();
            entity.Property(x => x.CitySlug).HasColumnName("city_slug").HasMaxLength(64).IsRequired();
            entity.Property(x => x.EntrySlug).HasColumnName("entry_slug").HasMaxLength(120).IsRequired();
            entity.Property(x => x.ClaimantRole).HasColumnName("claimant_role").HasMaxLength(80).IsRequired();
            entity.Property(x => x.ProposedChanges).HasColumnName("proposed_changes").HasMaxLength(800).IsRequired();
            entity.Property(x => x.Status).HasColumnName("status").HasMaxLength(20).IsRequired();
            entity.Property(x => x.ModeratorNote).HasColumnName("moderator_note").HasMaxLength(400);
            entity.Property(x => x.ModeratedByUserId).HasColumnName("moderated_by_user_id");
            entity.Property(x => x.CreatedUtc).HasColumnName("created_utc").IsRequired();
            entity.Property(x => x.UpdatedUtc).HasColumnName("updated_utc").IsRequired();
            entity.Property(x => x.ModeratedUtc).HasColumnName("moderated_utc");
            entity.HasIndex(x => x.ClaimedByUserId).HasDatabaseName("ix_business_claims_user");
            entity.HasIndex(x => new { x.CitySlug, x.Status }).HasDatabaseName("ix_business_claims_city_status");
        });

        builder.Entity<PortalAuditEvent>(entity =>
        {
            entity.ToTable("portal_audit_events");
            entity.HasKey(x => x.Id).HasName("pk_portal_audit_events");
            entity.Property(x => x.Id).HasColumnName("id").ValueGeneratedNever();
            entity.Property(x => x.ActorUserId).HasColumnName("actor_user_id");
            entity.Property(x => x.Action).HasColumnName("action").HasMaxLength(80).IsRequired();
            entity.Property(x => x.TargetType).HasColumnName("target_type").HasMaxLength(60).IsRequired();
            entity.Property(x => x.TargetId).HasColumnName("target_id").HasMaxLength(120).IsRequired();
            entity.Property(x => x.Summary).HasColumnName("summary").HasMaxLength(400).IsRequired();
            entity.Property(x => x.CreatedUtc).HasColumnName("created_utc").IsRequired();
            entity.HasIndex(x => x.CreatedUtc).HasDatabaseName("ix_portal_audit_events_created");
        });
    }
}
