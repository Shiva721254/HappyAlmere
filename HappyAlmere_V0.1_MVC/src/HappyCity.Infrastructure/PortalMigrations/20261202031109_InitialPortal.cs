using System;
using Microsoft.EntityFrameworkCore.Migrations;

#nullable disable

namespace HappyCity.Infrastructure.PortalMigrations
{
    /// <inheritdoc />
    public partial class InitialPortal : Migration
    {
        /// <inheritdoc />
        protected override void Up(MigrationBuilder migrationBuilder)
        {
            migrationBuilder.EnsureSchema(
                name: "portal");

            migrationBuilder.CreateTable(
                name: "business_claims",
                schema: "portal",
                columns: table => new
                {
                    id = table.Column<Guid>(type: "uuid", nullable: false),
                    claimed_by_user_id = table.Column<Guid>(type: "uuid", nullable: false),
                    city_slug = table.Column<string>(type: "character varying(64)", maxLength: 64, nullable: false),
                    entry_slug = table.Column<string>(type: "character varying(120)", maxLength: 120, nullable: false),
                    claimant_role = table.Column<string>(type: "character varying(80)", maxLength: 80, nullable: false),
                    proposed_changes = table.Column<string>(type: "character varying(800)", maxLength: 800, nullable: false),
                    status = table.Column<string>(type: "character varying(20)", maxLength: 20, nullable: false),
                    moderator_note = table.Column<string>(type: "character varying(400)", maxLength: 400, nullable: true),
                    moderated_by_user_id = table.Column<Guid>(type: "uuid", nullable: true),
                    created_utc = table.Column<DateTimeOffset>(type: "timestamp with time zone", nullable: false),
                    updated_utc = table.Column<DateTimeOffset>(type: "timestamp with time zone", nullable: false),
                    moderated_utc = table.Column<DateTimeOffset>(type: "timestamp with time zone", nullable: true)
                },
                constraints: table =>
                {
                    table.PrimaryKey("pk_business_claims", x => x.id);
                    table.CheckConstraint("ck_business_claims_entry_slug", "length(btrim(entry_slug)) > 0");
                    table.CheckConstraint("ck_business_claims_status", "status IN ('pending','approved','rejected','withdrawn')");
                });

            migrationBuilder.CreateTable(
                name: "business_submissions",
                schema: "portal",
                columns: table => new
                {
                    id = table.Column<Guid>(type: "uuid", nullable: false),
                    submitted_by_user_id = table.Column<Guid>(type: "uuid", nullable: false),
                    city_slug = table.Column<string>(type: "character varying(64)", maxLength: 64, nullable: false),
                    title = table.Column<string>(type: "character varying(120)", maxLength: 120, nullable: false),
                    category = table.Column<string>(type: "character varying(40)", maxLength: 40, nullable: false),
                    district = table.Column<string>(type: "character varying(60)", maxLength: 60, nullable: false),
                    description = table.Column<string>(type: "character varying(600)", maxLength: 600, nullable: false),
                    official_domain = table.Column<string>(type: "character varying(100)", maxLength: 100, nullable: true),
                    contact_note = table.Column<string>(type: "character varying(300)", maxLength: 300, nullable: true),
                    status = table.Column<string>(type: "character varying(20)", maxLength: 20, nullable: false),
                    moderator_note = table.Column<string>(type: "character varying(400)", maxLength: 400, nullable: true),
                    moderated_by_user_id = table.Column<Guid>(type: "uuid", nullable: true),
                    created_utc = table.Column<DateTimeOffset>(type: "timestamp with time zone", nullable: false),
                    updated_utc = table.Column<DateTimeOffset>(type: "timestamp with time zone", nullable: false),
                    moderated_utc = table.Column<DateTimeOffset>(type: "timestamp with time zone", nullable: true),
                    published_slug = table.Column<string>(type: "character varying(120)", maxLength: 120, nullable: true)
                },
                constraints: table =>
                {
                    table.PrimaryKey("pk_business_submissions", x => x.id);
                    table.CheckConstraint("ck_business_submissions_status", "status IN ('pending','approved','rejected','withdrawn')");
                    table.CheckConstraint("ck_business_submissions_title", "length(btrim(title)) > 0");
                });

            migrationBuilder.CreateTable(
                name: "portal_audit_events",
                schema: "portal",
                columns: table => new
                {
                    id = table.Column<Guid>(type: "uuid", nullable: false),
                    actor_user_id = table.Column<Guid>(type: "uuid", nullable: true),
                    action = table.Column<string>(type: "character varying(80)", maxLength: 80, nullable: false),
                    target_type = table.Column<string>(type: "character varying(60)", maxLength: 60, nullable: false),
                    target_id = table.Column<string>(type: "character varying(120)", maxLength: 120, nullable: false),
                    summary = table.Column<string>(type: "character varying(400)", maxLength: 400, nullable: false),
                    created_utc = table.Column<DateTimeOffset>(type: "timestamp with time zone", nullable: false)
                },
                constraints: table =>
                {
                    table.PrimaryKey("pk_portal_audit_events", x => x.id);
                });

            migrationBuilder.CreateTable(
                name: "user_favorites",
                schema: "portal",
                columns: table => new
                {
                    id = table.Column<Guid>(type: "uuid", nullable: false),
                    user_id = table.Column<Guid>(type: "uuid", nullable: false),
                    city_slug = table.Column<string>(type: "character varying(64)", maxLength: 64, nullable: false),
                    entry_slug = table.Column<string>(type: "character varying(120)", maxLength: 120, nullable: false),
                    created_utc = table.Column<DateTimeOffset>(type: "timestamp with time zone", nullable: false)
                },
                constraints: table =>
                {
                    table.PrimaryKey("pk_user_favorites", x => x.id);
                    table.CheckConstraint("ck_user_favorites_city_slug", "length(btrim(city_slug)) > 0");
                    table.CheckConstraint("ck_user_favorites_entry_slug", "length(btrim(entry_slug)) > 0");
                });

            migrationBuilder.CreateIndex(
                name: "ix_business_claims_city_status",
                schema: "portal",
                table: "business_claims",
                columns: new[] { "city_slug", "status" });

            migrationBuilder.CreateIndex(
                name: "ix_business_claims_user",
                schema: "portal",
                table: "business_claims",
                column: "claimed_by_user_id");

            migrationBuilder.CreateIndex(
                name: "ix_business_submissions_city_status",
                schema: "portal",
                table: "business_submissions",
                columns: new[] { "city_slug", "status" });

            migrationBuilder.CreateIndex(
                name: "ix_business_submissions_user",
                schema: "portal",
                table: "business_submissions",
                column: "submitted_by_user_id");

            migrationBuilder.CreateIndex(
                name: "ix_portal_audit_events_created",
                schema: "portal",
                table: "portal_audit_events",
                column: "created_utc");

            migrationBuilder.CreateIndex(
                name: "ix_user_favorites_user_city",
                schema: "portal",
                table: "user_favorites",
                columns: new[] { "user_id", "city_slug" });

            migrationBuilder.CreateIndex(
                name: "ux_user_favorites_user_city_entry",
                schema: "portal",
                table: "user_favorites",
                columns: new[] { "user_id", "city_slug", "entry_slug" },
                unique: true);
        }

        /// <inheritdoc />
        protected override void Down(MigrationBuilder migrationBuilder)
        {
            migrationBuilder.DropTable(
                name: "business_claims",
                schema: "portal");

            migrationBuilder.DropTable(
                name: "business_submissions",
                schema: "portal");

            migrationBuilder.DropTable(
                name: "portal_audit_events",
                schema: "portal");

            migrationBuilder.DropTable(
                name: "user_favorites",
                schema: "portal");
        }
    }
}
