// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Icon registry for stackiq (ADR-077 semantic icon vocabulary).
//
// CnAppNav, CnIcon, CnIndexPage / CnDetailPage headers and empty states resolve
// an `icon` by PascalCase name through the registry that `registerIcons()`
// populates. A name that is not registered renders NO icon in the navigation —
// not a fallback glyph — so this file must cover every `icon` the manifests and
// register files name. Keep it in sync when you add a menu entry.
//
// Generated from the app's own manifests; every name is verified to exist in
// vue-material-design-icons.

import AccountBoxOutline from 'vue-material-design-icons/AccountBoxOutline.vue'
import AccountCheckOutline from 'vue-material-design-icons/AccountCheckOutline.vue'
import AccountClockOutline from 'vue-material-design-icons/AccountClockOutline.vue'
import AccountGroup from 'vue-material-design-icons/AccountGroup.vue'
import AccountGroupOutline from 'vue-material-design-icons/AccountGroupOutline.vue'
import AccountMultiple from 'vue-material-design-icons/AccountMultiple.vue'
import AlertCircle from 'vue-material-design-icons/AlertCircle.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import Api from 'vue-material-design-icons/Api.vue'
import ApplicationOutline from 'vue-material-design-icons/ApplicationOutline.vue'
import ArchiveOutline from 'vue-material-design-icons/ArchiveOutline.vue'
import ArrowRight from 'vue-material-design-icons/ArrowRight.vue'
import BookmarkOutline from 'vue-material-design-icons/BookmarkOutline.vue'
import BookOpenVariant from 'vue-material-design-icons/BookOpenVariant.vue'
import BookOpenVariantOutline from 'vue-material-design-icons/BookOpenVariantOutline.vue'
import BriefcaseOutline from 'vue-material-design-icons/BriefcaseOutline.vue'
import Calendar from 'vue-material-design-icons/Calendar.vue'
import CardTextOutline from 'vue-material-design-icons/CardTextOutline.vue'
import ChartBar from 'vue-material-design-icons/ChartBar.vue'
import ChartBoxOutline from 'vue-material-design-icons/ChartBoxOutline.vue'
import ChartLine from 'vue-material-design-icons/ChartLine.vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import CheckCircleOutline from 'vue-material-design-icons/CheckCircleOutline.vue'
import ClipboardCheckOutline from 'vue-material-design-icons/ClipboardCheckOutline.vue'
import ClipboardListOutline from 'vue-material-design-icons/ClipboardListOutline.vue'
import ClockAlert from 'vue-material-design-icons/ClockAlert.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import CogOutline from 'vue-material-design-icons/CogOutline.vue'
import CommentOutline from 'vue-material-design-icons/CommentOutline.vue'
import CommentQuestionOutline from 'vue-material-design-icons/CommentQuestionOutline.vue'
import CompareHorizontal from 'vue-material-design-icons/CompareHorizontal.vue'
import ContentDuplicate from 'vue-material-design-icons/ContentDuplicate.vue'
import ContentSaveOutline from 'vue-material-design-icons/ContentSaveOutline.vue'
import Cube from 'vue-material-design-icons/Cube.vue'
import CurrencyEur from 'vue-material-design-icons/CurrencyEur.vue'
import Database from 'vue-material-design-icons/Database.vue'
import DatabaseArrowUp from 'vue-material-design-icons/DatabaseArrowUp.vue'
import DatabaseClockOutline from 'vue-material-design-icons/DatabaseClockOutline.vue'
import DatabaseImportOutline from 'vue-material-design-icons/DatabaseImportOutline.vue'
import Domain from 'vue-material-design-icons/Domain.vue'
import Download from 'vue-material-design-icons/Download.vue'
import Eye from 'vue-material-design-icons/Eye.vue'
import EyeOutline from 'vue-material-design-icons/EyeOutline.vue'
import FileCertificateOutline from 'vue-material-design-icons/FileCertificateOutline.vue'
import FileDelimitedOutline from 'vue-material-design-icons/FileDelimitedOutline.vue'
import FileDocument from 'vue-material-design-icons/FileDocument.vue'
import FileDocumentEdit from 'vue-material-design-icons/FileDocumentEdit.vue'
import FileExcelOutline from 'vue-material-design-icons/FileExcelOutline.vue'
import FileSign from 'vue-material-design-icons/FileSign.vue'
import FileTableOutline from 'vue-material-design-icons/FileTableOutline.vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import FormatListBulleted from 'vue-material-design-icons/FormatListBulleted.vue'
import FormatListNumbered from 'vue-material-design-icons/FormatListNumbered.vue'
import Gauge from 'vue-material-design-icons/Gauge.vue'
import Gavel from 'vue-material-design-icons/Gavel.vue'
import Handshake from 'vue-material-design-icons/Handshake.vue'
import HandshakeOutline from 'vue-material-design-icons/HandshakeOutline.vue'
import HeartPulse from 'vue-material-design-icons/HeartPulse.vue'
import History from 'vue-material-design-icons/History.vue'
import HomeOutline from 'vue-material-design-icons/HomeOutline.vue'
import Link from 'vue-material-design-icons/Link.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import MapMarkerPath from 'vue-material-design-icons/MapMarkerPath.vue'
import MapOutline from 'vue-material-design-icons/MapOutline.vue'
import NoteTextOutline from 'vue-material-design-icons/NoteTextOutline.vue'
import OfficeBuilding from 'vue-material-design-icons/OfficeBuilding.vue'
import OfficeBuildingOutline from 'vue-material-design-icons/OfficeBuildingOutline.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import Package from 'vue-material-design-icons/Package.vue'
import PackageVariant from 'vue-material-design-icons/PackageVariant.vue'
import PackageVariantClosed from 'vue-material-design-icons/PackageVariantClosed.vue'
import PencilOutline from 'vue-material-design-icons/PencilOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import PowerPlugOutline from 'vue-material-design-icons/PowerPlugOutline.vue'
import PuzzleOutline from 'vue-material-design-icons/PuzzleOutline.vue'
import RobotOutline from 'vue-material-design-icons/RobotOutline.vue'
import ScaleBalance from 'vue-material-design-icons/ScaleBalance.vue'
import Send from 'vue-material-design-icons/Send.vue'
import Server from 'vue-material-design-icons/Server.vue'
import ShieldAlert from 'vue-material-design-icons/ShieldAlert.vue'
import ShieldAlertOutline from 'vue-material-design-icons/ShieldAlertOutline.vue'
import ShieldCheckOutline from 'vue-material-design-icons/ShieldCheckOutline.vue'
import ShieldLockOutline from 'vue-material-design-icons/ShieldLockOutline.vue'
import ShieldOutline from 'vue-material-design-icons/ShieldOutline.vue'
import Sitemap from 'vue-material-design-icons/Sitemap.vue'
import SitemapOutline from 'vue-material-design-icons/SitemapOutline.vue'
import SourceBranch from 'vue-material-design-icons/SourceBranch.vue'
import Star from 'vue-material-design-icons/Star.vue'
import StoreOutline from 'vue-material-design-icons/StoreOutline.vue'
import SwapHorizontal from 'vue-material-design-icons/SwapHorizontal.vue'
import Sync from 'vue-material-design-icons/Sync.vue'
import TagOutline from 'vue-material-design-icons/TagOutline.vue'
import TransitConnectionVariant from 'vue-material-design-icons/TransitConnectionVariant.vue'
import ViewDashboardOutline from 'vue-material-design-icons/ViewDashboardOutline.vue'
import ViewGridOutline from 'vue-material-design-icons/ViewGridOutline.vue'
import ViewModule from 'vue-material-design-icons/ViewModule.vue'
import Web from 'vue-material-design-icons/Web.vue'

export default {
	AccountBoxOutline,
	AccountCheckOutline,
	AccountClockOutline,
	AccountGroup,
	AccountGroupOutline,
	AccountMultiple,
	AlertCircle,
	AlertCircleOutline,
	Api,
	ApplicationOutline,
	ArchiveOutline,
	ArrowRight,
	BookmarkOutline,
	BookOpenVariant,
	BookOpenVariantOutline,
	BriefcaseOutline,
	Calendar,
	CardTextOutline,
	ChartBar,
	ChartBoxOutline,
	ChartLine,
	CheckCircle,
	CheckCircleOutline,
	ClipboardCheckOutline,
	ClipboardListOutline,
	ClockAlert,
	ClockOutline,
	CogOutline,
	CommentOutline,
	CommentQuestionOutline,
	CompareHorizontal,
	ContentDuplicate,
	ContentSaveOutline,
	Cube,
	CurrencyEur,
	Database,
	DatabaseArrowUp,
	DatabaseClockOutline,
	DatabaseImportOutline,
	Domain,
	Download,
	Eye,
	EyeOutline,
	FileCertificateOutline,
	FileDelimitedOutline,
	FileDocument,
	FileDocumentEdit,
	FileExcelOutline,
	FileSign,
	FileTableOutline,
	FolderOutline,
	FormatListBulleted,
	FormatListNumbered,
	Gauge,
	Gavel,
	Handshake,
	HandshakeOutline,
	HeartPulse,
	History,
	HomeOutline,
	Link,
	LinkVariant,
	MapMarkerPath,
	MapOutline,
	NoteTextOutline,
	OfficeBuilding,
	OfficeBuildingOutline,
	OpenInNew,
	Package,
	PackageVariant,
	PackageVariantClosed,
	PencilOutline,
	Plus,
	PowerPlugOutline,
	PuzzleOutline,
	RobotOutline,
	ScaleBalance,
	Send,
	Server,
	ShieldAlert,
	ShieldAlertOutline,
	ShieldCheckOutline,
	ShieldLockOutline,
	ShieldOutline,
	Sitemap,
	SitemapOutline,
	SourceBranch,
	Star,
	StoreOutline,
	SwapHorizontal,
	Sync,
	TagOutline,
	TransitConnectionVariant,
	ViewDashboardOutline,
	ViewGridOutline,
	ViewModule,
	Web,
}
