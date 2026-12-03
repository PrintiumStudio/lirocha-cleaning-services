import {operations,operation,type Operation} from '../operations/registry';
export type AdvancedOperation=Operation&{keyed?:boolean;structured?:'estimate'|'property'|'weekdays';preview?:'quote.calculate'|'booking.preview'};
export const advancedOperations:readonly AdvancedOperation[]=Object.freeze([
  {
    "id": "crm.estimate-create",
    "module": "crm",
    "label": "Create service estimate",
    "method": "POST",
    "path": "admin/estimates",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "lead_id",
        "label": "Lead ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "service",
        "label": "Service",
        "kind": "choice",
        "options": [
          "residential",
          "deep",
          "move",
          "commercial"
        ],
        "initial": "residential"
      },
      {
        "key": "frequency",
        "label": "Frequency",
        "kind": "choice",
        "options": [
          "onetime",
          "monthly",
          "biweekly",
          "weekly"
        ],
        "initial": "onetime"
      },
      {
        "key": "city",
        "label": "City",
        "kind": "choice",
        "options": [
          "Manchester",
          "Bedford",
          "Goffstown",
          "Hooksett",
          "Auburn",
          "Derry",
          "Nashua",
          "Salem",
          "Other"
        ],
        "initial": "Manchester"
      }
    ],
    "required": [
      "id",
      "status",
      "total_cents"
    ],
    "show": [
      "id",
      "status",
      "total_cents",
      "time"
    ],
    "write": true,
    "fixed": {
      "version": 1
    },
    "structured": "estimate"
  },
  {
    "id": "crm.estimate-transition",
    "module": "crm",
    "label": "Change estimate status",
    "method": "POST",
    "path": "admin/estimates/{id}/transition",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Estimate ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "expected_status",
        "label": "Current status",
        "kind": "choice",
        "options": [
          "draft",
          "requested"
        ],
        "initial": "draft"
      },
      {
        "key": "status",
        "label": "New status",
        "kind": "choice",
        "options": [
          "requested",
          "accepted",
          "declined",
          "expired"
        ],
        "initial": "requested"
      }
    ],
    "required": [
      "id",
      "status"
    ],
    "show": [
      "id",
      "status"
    ],
    "write": true
  },
  {
    "id": "crm.job-create",
    "module": "crm",
    "label": "Create service job",
    "method": "POST",
    "path": "admin/jobs",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "estimate_id",
        "label": "Accepted estimate ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "status"
    ],
    "show": [
      "id",
      "status"
    ],
    "write": true
  },
  {
    "id": "crm.schedule",
    "module": "crm",
    "label": "Schedule service",
    "method": "POST",
    "path": "admin/jobs/{id}/schedule",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Job ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "expected_status",
        "label": "Current status",
        "kind": "choice",
        "options": [
          "pending",
          "scheduled"
        ],
        "initial": "pending"
      },
      {
        "key": "starts_at",
        "label": "Start (local ISO with UTC offset)",
        "kind": "text",
        "max": 25,
        "initial": "2090-02-10T09:00:00-05:00"
      },
      {
        "key": "ends_at",
        "label": "End (local ISO with UTC offset)",
        "kind": "text",
        "max": 25,
        "initial": "2090-02-10T10:00:00-05:00"
      }
    ],
    "required": [
      "id",
      "schedule_id",
      "status"
    ],
    "show": [
      "id",
      "schedule_id",
      "status"
    ],
    "write": true,
    "fixed": {
      "timezone": "America/New_York"
    }
  },
  {
    "id": "crm.job-transition",
    "module": "crm",
    "label": "Change job status",
    "method": "POST",
    "path": "admin/jobs/{id}/transition",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Job ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "expected_status",
        "label": "Current status",
        "kind": "choice",
        "options": [
          "pending",
          "scheduled",
          "active"
        ],
        "initial": "pending"
      },
      {
        "key": "status",
        "label": "New status",
        "kind": "choice",
        "options": [
          "active",
          "completed",
          "cancelled"
        ],
        "initial": "active"
      }
    ],
    "required": [
      "id",
      "status"
    ],
    "show": [
      "id",
      "status"
    ],
    "write": true
  },
  {
    "id": "crm.audit",
    "module": "crm",
    "label": "Audit history",
    "method": "GET",
    "path": "admin/audit",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "limit",
        "label": "Page size",
        "kind": "int",
        "min": 1,
        "max": 50,
        "initial": "25"
      },
      {
        "key": "offset",
        "label": "Offset",
        "kind": "int",
        "min": 0,
        "max": 99999,
        "initial": "0"
      }
    ],
    "required": [
      "items"
    ],
    "show": [
      "items"
    ],
    "write": false,
    "page": "offset",
    "columns": [
      "id",
      "actor_id",
      "action",
      "entity_type",
      "entity_id",
      "outcome",
      "created_at"
    ]
  },
  {
    "id": "home-dna.create",
    "module": "home-dna",
    "label": "Create property",
    "method": "POST",
    "path": "admin/home-dna/create",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "client_id",
        "label": "Client ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "profile.label",
        "label": "Property label",
        "kind": "text",
        "max": 80,
        "initial": ""
      },
      {
        "key": "profile.sqft",
        "label": "Total square feet",
        "kind": "int",
        "min": 100,
        "max": 100000,
        "initial": "1200"
      }
    ],
    "required": [
      "id",
      "client_id",
      "revision",
      "profile"
    ],
    "show": [
      "id",
      "client_id",
      "revision",
      "profile"
    ],
    "write": true,
    "structured": "property",
    "keyed": true
  },
  {
    "id": "home-dna.revise",
    "module": "home-dna",
    "label": "Revise property",
    "method": "POST",
    "path": "admin/home-dna/revise",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Property ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "expected_revision",
        "label": "Current revision",
        "kind": "int",
        "min": 1,
        "max": 1000000,
        "initial": "1"
      },
      {
        "key": "profile.label",
        "label": "Property label",
        "kind": "text",
        "max": 80,
        "initial": ""
      },
      {
        "key": "profile.sqft",
        "label": "Total square feet",
        "kind": "int",
        "min": 100,
        "max": 100000,
        "initial": "1200"
      }
    ],
    "required": [
      "id",
      "client_id",
      "revision",
      "profile"
    ],
    "show": [
      "id",
      "client_id",
      "revision",
      "profile"
    ],
    "write": true,
    "structured": "property"
  },
  {
    "id": "quote.save",
    "module": "quote",
    "label": "Save reviewed quote",
    "method": "POST",
    "path": "admin/smart-quote/save",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "property_id",
        "label": "Property ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "property_revision",
        "label": "Property revision",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "policy_version",
        "label": "Policy version",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "service",
        "label": "Service",
        "kind": "choice",
        "options": [
          "residential",
          "deep",
          "move",
          "commercial"
        ],
        "initial": "residential"
      },
      {
        "key": "frequency",
        "label": "Frequency",
        "kind": "choice",
        "options": [
          "onetime",
          "monthly",
          "biweekly",
          "weekly"
        ],
        "initial": "onetime"
      },
      {
        "key": "city",
        "label": "City",
        "kind": "choice",
        "options": [
          "Manchester",
          "Bedford",
          "Goffstown",
          "Hooksett",
          "Auburn",
          "Derry",
          "Nashua",
          "Salem",
          "Other"
        ],
        "initial": "Manchester"
      },
      {
        "key": "crew",
        "label": "Crew size",
        "kind": "int",
        "min": 1,
        "max": 12,
        "initial": "1"
      },
      {
        "key": "travel_minutes",
        "label": "Travel minutes",
        "kind": "int",
        "min": 0,
        "max": 480,
        "initial": "0"
      },
      {
        "key": "distance_hundredths",
        "label": "Distance (hundredths of a mile)",
        "kind": "int",
        "min": 0,
        "max": 100000,
        "initial": "0"
      },
      {
        "key": "extras.oven",
        "label": "oven",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.refrigerator",
        "label": "refrigerator",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.interior_windows",
        "label": "interior windows",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.inside_cabinets",
        "label": "inside cabinets",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.bed_linen",
        "label": "bed linen",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "extras.baseboards",
        "label": "baseboards",
        "kind": "int",
        "min": 0,
        "max": 10,
        "initial": "0"
      },
      {
        "key": "proposed_cents",
        "label": "Proposed price (USD cents)",
        "kind": "int",
        "min": 0,
        "max": 2000000000,
        "nullable": true
      }
    ],
    "required": [
      "id",
      "property_revision",
      "policy_version",
      "result"
    ],
    "show": [
      "id",
      "property_revision",
      "policy_version",
      "result"
    ],
    "write": true,
    "keyed": true,
    "preview": "quote.calculate"
  },
  {
    "id": "booking.capacity-save",
    "module": "booking",
    "label": "Save team capacity",
    "method": "POST",
    "path": "admin/smart-booking/save-capacity",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "team_id",
        "label": "Team ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "expected_revision",
        "label": "Current revision (0 if new)",
        "kind": "int",
        "min": 0,
        "max": 999999,
        "initial": "0"
      },
      {
        "key": "config.crew",
        "label": "Crew size",
        "kind": "int",
        "min": 1,
        "max": 12,
        "initial": "1"
      },
      {
        "key": "config.work_start",
        "label": "Work start minute",
        "kind": "int",
        "min": 0,
        "max": 1439,
        "initial": "480"
      },
      {
        "key": "config.work_end",
        "label": "Work end minute",
        "kind": "int",
        "min": 0,
        "max": 1439,
        "initial": "1020"
      },
      {
        "key": "config.break_start",
        "label": "Break start minute",
        "kind": "int",
        "min": 0,
        "max": 1439,
        "initial": "720"
      },
      {
        "key": "config.break_end",
        "label": "Break end minute",
        "kind": "int",
        "min": 0,
        "max": 1439,
        "initial": "750"
      },
      {
        "key": "config.buffer_minutes",
        "label": "Buffer minutes",
        "kind": "int",
        "min": 0,
        "max": 60,
        "initial": "15"
      }
    ],
    "required": [
      "revision",
      "config"
    ],
    "show": [
      "revision",
      "config"
    ],
    "write": true,
    "structured": "weekdays"
  },
  {
    "id": "booking.save",
    "module": "booking",
    "label": "Save reviewed booking proposal",
    "method": "POST",
    "path": "admin/smart-booking/save",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "quote_id",
        "label": "Quote ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "start_date",
        "label": "Start date",
        "kind": "date",
        "initial": "2090-02-10"
      },
      {
        "key": "start_minute",
        "label": "Start minute after midnight",
        "kind": "int",
        "min": 0,
        "max": 1439,
        "initial": "540"
      },
      {
        "key": "count",
        "label": "Occurrences",
        "kind": "int",
        "min": 1,
        "max": 12,
        "initial": "1"
      },
      {
        "key": "team_ids",
        "label": "One eligible team ID",
        "kind": "ids"
      },
      {
        "key": "state",
        "label": "State code",
        "kind": "text",
        "max": 2,
        "initial": "NH"
      },
      {
        "key": "locality_key",
        "label": "Locality key",
        "kind": "text",
        "max": 80
      },
      {
        "key": "area_revision",
        "label": "Coverage revision",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "route.destination_lat",
        "label": "Destination latitude",
        "kind": "decimal",
        "min": -90,
        "max": 90,
        "nullable": false
      },
      {
        "key": "route.destination_lon",
        "label": "Destination longitude",
        "kind": "decimal",
        "min": -180,
        "max": 180,
        "nullable": false
      },
      {
        "key": "route.out_minutes",
        "label": "Outbound minutes",
        "kind": "int",
        "min": 0,
        "max": 360,
        "initial": "0"
      },
      {
        "key": "route.in_minutes",
        "label": "Return minutes",
        "kind": "int",
        "min": 0,
        "max": 360,
        "initial": "0"
      },
      {
        "key": "route.out_tenths",
        "label": "Outbound tenths of a mile",
        "kind": "int",
        "min": 0,
        "max": 3000,
        "initial": "0"
      },
      {
        "key": "route.in_tenths",
        "label": "Return tenths of a mile",
        "kind": "int",
        "min": 0,
        "max": 3000,
        "initial": "0"
      },
      {
        "key": "replace_id",
        "label": "Existing proposal ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      },
      {
        "key": "capacity_revision",
        "label": "Current capacity revision",
        "kind": "int",
        "min": 1,
        "max": 1000000,
        "initial": "1"
      }
    ],
    "required": [
      "id",
      "status",
      "snapshot"
    ],
    "show": [
      "id",
      "status",
      "snapshot"
    ],
    "write": true,
    "keyed": true,
    "preview": "booking.preview",
    "fixed": {
      "route.mode": "manual"
    }
  },
  {
    "id": "booking.cancel",
    "module": "booking",
    "label": "Cancel saved proposal",
    "method": "POST",
    "path": "admin/smart-booking/cancel",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Proposal ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "status",
      "booking_authorized"
    ],
    "show": [
      "id",
      "status",
      "booking_authorized"
    ],
    "write": true
  },
  {
    "id": "governance.team-get",
    "module": "governance",
    "label": "Team member details",
    "method": "GET",
    "path": "admin/governance/team/{id}",
    "roles": [
      "owner",
      "staff",
      "viewer"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Team ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id",
      "active"
    ],
    "show": [
      "id",
      "display_name",
      "work_role",
      "active",
      "created_at",
      "updated_at"
    ],
    "write": false
  },
  {
    "id": "governance.team-update",
    "module": "governance",
    "label": "Update team member",
    "method": "POST",
    "path": "admin/governance/team/{id}/update",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "id",
        "label": "Team ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "display_name",
        "label": "Display name",
        "kind": "text",
        "max": 120,
        "initial": ""
      },
      {
        "key": "work_role",
        "label": "Work role",
        "kind": "text",
        "max": 80,
        "initial": "Contractor"
      },
      {
        "key": "expected_active",
        "label": "Current active state",
        "kind": "choice",
        "options": [
          "false",
          "true"
        ],
        "initial": "true"
      },
      {
        "key": "active",
        "label": "New active state",
        "kind": "choice",
        "options": [
          "false",
          "true"
        ],
        "initial": "true"
      }
    ],
    "required": [
      "id",
      "active"
    ],
    "show": [
      "id",
      "active"
    ],
    "write": true
  },
  {
    "id": "governance.assign",
    "module": "governance",
    "label": "Assign team to job",
    "method": "POST",
    "path": "admin/governance/assignments",
    "roles": [
      "owner",
      "staff"
    ],
    "fields": [
      {
        "key": "job_id",
        "label": "Job ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "team_id",
        "label": "Team ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "expected_team_id",
        "label": "Current team ID (empty for unassigned)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      }
    ],
    "required": [
      "id",
      "job_id",
      "team_id"
    ],
    "show": [
      "id",
      "job_id",
      "team_id"
    ],
    "write": true
  },
  {
    "id": "quality.create",
    "module": "quality",
    "label": "Create inspection",
    "method": "POST",
    "path": "admin/quality/create",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "job_id",
        "label": "Job ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "property_id",
        "label": "Property ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id"
    ],
    "write": true,
    "keyed": true
  },
  {
    "id": "quality.event",
    "module": "quality",
    "label": "Record inspection assessment",
    "method": "POST",
    "path": "admin/quality/event",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "inspection_id",
        "label": "Inspection ID",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991
      },
      {
        "key": "kind",
        "label": "Event",
        "kind": "choice",
        "options": [
          "assess",
          "verify",
          "finalize"
        ],
        "initial": "assess"
      },
      {
        "key": "item_key",
        "label": "Checklist item key",
        "kind": "text",
        "max": 100,
        "initial": "safety",
        "nullable": true
      },
      {
        "key": "result",
        "label": "Result",
        "kind": "choice",
        "options": [
          "pass",
          "fail",
          "na",
          "none"
        ],
        "initial": "pass"
      },
      {
        "key": "reason",
        "label": "Reason",
        "kind": "choice",
        "options": [
          "none",
          "not_present",
          "not_in_scope",
          "access_denied",
          "missed_task",
          "residue",
          "dust",
          "streaks",
          "safety",
          "damage",
          "other"
        ],
        "initial": "none"
      }
    ],
    "required": [
      "event_id"
    ],
    "show": [
      "event_id"
    ],
    "write": true,
    "keyed": true,
    "fixed": {
      "stars": null
    }
  },
  {
    "id": "inventory.product",
    "module": "inventory",
    "label": "Register product",
    "method": "POST",
    "path": "admin/inventory/product",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "sku",
        "label": "SKU",
        "kind": "text",
        "max": 32,
        "initial": ""
      },
      {
        "key": "label",
        "label": "Product label",
        "kind": "text",
        "max": 80,
        "initial": ""
      },
      {
        "key": "kind",
        "label": "Product kind",
        "kind": "choice",
        "options": [
          "consumable",
          "equipment"
        ],
        "initial": "consumable"
      },
      {
        "key": "category",
        "label": "Category",
        "kind": "choice",
        "options": [
          "ppe",
          "cloth",
          "paper",
          "equipment",
          "other",
          "chemical"
        ],
        "initial": "ppe"
      },
      {
        "key": "unit",
        "label": "Unit",
        "kind": "choice",
        "options": [
          "each",
          "ml",
          "g"
        ],
        "initial": "each"
      },
      {
        "key": "hazard",
        "label": "Hazard",
        "kind": "choice",
        "options": [
          "none",
          "irritant",
          "corrosive",
          "flammable",
          "other"
        ],
        "initial": "none"
      },
      {
        "key": "contains_bleach",
        "label": "Contains bleach",
        "kind": "choice",
        "options": [
          "false",
          "true"
        ],
        "initial": "false"
      },
      {
        "key": "sds_ref",
        "label": "SDS reference (chemical only)",
        "kind": "text",
        "max": 68,
        "initial": "",
        "nullable": true
      },
      {
        "key": "min_qty",
        "label": "Minimum quantity",
        "kind": "int",
        "min": 0,
        "max": 100000000,
        "initial": "0"
      },
      {
        "key": "max_qty",
        "label": "Maximum quantity",
        "kind": "int",
        "min": 1,
        "max": 100000000,
        "initial": "100"
      },
      {
        "key": "lead_days",
        "label": "Lead days",
        "kind": "int",
        "min": 1,
        "max": 90,
        "initial": "3"
      },
      {
        "key": "safety_days",
        "label": "Safety days",
        "kind": "int",
        "min": 0,
        "max": 30,
        "initial": "2"
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id"
    ],
    "write": true,
    "keyed": true
  },
  {
    "id": "inventory.location",
    "module": "inventory",
    "label": "Register stock location",
    "method": "POST",
    "path": "admin/inventory/location",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "label",
        "label": "Location label",
        "kind": "text",
        "max": 80,
        "initial": ""
      },
      {
        "key": "kind",
        "label": "Location kind",
        "kind": "choice",
        "options": [
          "central",
          "vehicle",
          "team",
          "property"
        ],
        "initial": "central"
      },
      {
        "key": "team_id",
        "label": "Team ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      },
      {
        "key": "property_id",
        "label": "Property ID (optional)",
        "kind": "int",
        "min": 1,
        "max": 9007199254740991,
        "nullable": true
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id"
    ],
    "write": true,
    "keyed": true
  },
  {
    "id": "inventory.supplier",
    "module": "inventory",
    "label": "Register supplier",
    "method": "POST",
    "path": "admin/inventory/supplier",
    "roles": [
      "owner"
    ],
    "fields": [
      {
        "key": "code",
        "label": "Supplier code (SYN- prefix)",
        "kind": "text",
        "max": 32,
        "initial": ""
      },
      {
        "key": "label",
        "label": "Supplier label",
        "kind": "text",
        "max": 80,
        "initial": ""
      },
      {
        "key": "lead_days",
        "label": "Lead days",
        "kind": "int",
        "min": 1,
        "max": 90,
        "initial": "3"
      }
    ],
    "required": [
      "id"
    ],
    "show": [
      "id"
    ],
    "write": true,
    "keyed": true
  }
]);
export const allOperations:readonly Operation[]=Object.freeze([...operations,...advancedOperations]);
export function advancedOperation(id:string){return advancedOperations.find(x=>x.id===id);}
export function resolveOperation(id:string,advanced=false):Operation{return advanced&&advancedOperation(id)||operation(id);}
