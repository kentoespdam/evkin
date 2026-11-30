import { Head, router, useForm } from "@inertiajs/react";
import { AlertCircle, CheckCircle2, Lock, Save } from "lucide-react";
import { useMemo } from "react";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import AppLayout from "@/layouts/app-layout";
import { yearsList } from "@/lib/utils";
import type { BreadcrumbItem } from "@/types";

interface MasterInputItem {
	id: string;
	seq: number;
	kode: string;
	description: string;
	satuan: string;
	formula: string;
	aspect?: { name: string } | null;
	masterSource?: { name: string } | null;
}

interface BaselinePageProps {
	year: number;
	inputs: { data: MasterInputItem[] } | MasterInputItem[];
	desemberNilais: Record<string, number>;
	rekapNilais: Record<string, number>;
	isBaselineConfigured: boolean;
	isLocked: boolean;
	canEdit: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
	{ title: "Beranda", href: "/dashboard" },
	{ title: "Master", href: "#" },
	{ title: "Setup Data Awal (Baseline)", href: "#" },
];

export default function BaselineIndex({
	year,
	inputs,
	desemberNilais,
	rekapNilais,
	isBaselineConfigured,
	isLocked,
	canEdit,
}: BaselinePageProps) {
	const inputList: MasterInputItem[] = useMemo(() => {
		if (Array.isArray(inputs)) {
			return inputs;
		}
		return inputs?.data ?? [];
	}, [inputs]);

	const availableYears = useMemo(() => {
		const currentYear = new Date().getFullYear();
		return yearsList(currentYear - 5, currentYear);
	}, []);

	const { data, setData, post, processing } = useForm({
		year,
		master_input_ids: inputList.map((item) => item.id),
		desember_nilais: inputList.map((item) => desemberNilais[item.id] ?? 0),
		rekap_nilais: inputList.map((item) => rekapNilais[item.id] ?? 0),
	});

	const handleYearChange = (newYear: string) => {
		router.get(
			"/master/baseline",
			{ year: newYear },
			{
				preserveState: false,
			},
		);
	};

	const handleDesemberChange = (index: number, val: string) => {
		const updated = [...data.desember_nilais];
		updated[index] = Number.parseFloat(val) || 0;
		setData("desember_nilais", updated);
	};

	const handleRekapChange = (index: number, val: string) => {
		const updated = [...data.rekap_nilais];
		updated[index] = Number.parseFloat(val) || 0;
		setData("rekap_nilais", updated);
	};

	const handleSubmit = (e: React.FormEvent) => {
		e.preventDefault();
		post("/master/baseline", {
			preserveScroll: true,
		});
	};

	return (
		<AppLayout breadcrumbs={breadcrumbs}>
			<Head title={`Setup Data Awal (Baseline ${year})`} />

			<div className="flex flex-col gap-6 p-4 md:p-6">
				<div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
					<div>
						<div className="flex items-center gap-2">
							<h1 className="text-2xl font-bold tracking-tight">Setup Data Awal (Baseline)</h1>
							{isLocked && (
								<Badge variant="secondary" className="gap-1 text-xs">
									<Lock className="h-3 w-3" /> Dikunci
								</Badge>
							)}
						</div>
						<p className="text-muted-foreground text-sm">
							Inisialisasi nilai transaksi Desember dan rekap tahunan acuan ({year}) untuk evaluasi kinerja.
						</p>
					</div>

					<div className="flex items-center gap-2">
						<span className="text-sm font-medium">Tahun Baseline:</span>
						<Select value={year.toString()} onValueChange={handleYearChange}>
							<SelectTrigger className="w-[120px]">
								<SelectValue placeholder="Pilih Tahun" />
							</SelectTrigger>
							<SelectContent>
								{availableYears.map((y) => (
									<SelectItem key={y} value={y.toString()}>
										{y}
									</SelectItem>
								))}
							</SelectContent>
						</Select>
					</div>
				</div>

				{isBaselineConfigured && (
					<Alert className="border-green-500/50 bg-green-50/50 text-green-900 dark:bg-green-950/20 dark:text-green-300">
						<CheckCircle2 className="h-4 w-4 text-green-600 dark:text-green-400" />
						<AlertTitle className="font-semibold">Baseline Terkonfigurasi</AlertTitle>
						<AlertDescription className="text-xs">
							Data baseline tahun {year} telah tersimpan dan dilindungi dari kalkulasi otomatis HitungJob.
						</AlertDescription>
					</Alert>
				)}

				{!canEdit && (
					<Alert variant="destructive">
						<AlertCircle className="h-4 w-4" />
						<AlertTitle className="font-semibold">Baseline Terkunci</AlertTitle>
						<AlertDescription className="text-xs">
							Tahun {year + 1} sudah memiliki transaksi aktif. Nilai baseline tidak dapat diubah kembali untuk menjaga
							integritas data.
						</AlertDescription>
					</Alert>
				)}

				<form onSubmit={handleSubmit}>
					<Card>
						<CardHeader className="pb-3">
							<CardTitle className="text-base font-semibold">Tabel Input Nilai Baseline ({year})</CardTitle>
							<CardDescription className="text-xs">
								Kolom <strong>Desember ({year})</strong> digunakan untuk formula perbandingan bulanan (_Prev Januari{" "}
								{year + 1}). Kolom <strong>Rekap Tahunan ({year})</strong> digunakan sebagai nilai capaian tahunan
								acuan.
							</CardDescription>
						</CardHeader>
						<CardContent>
							<div className="overflow-x-auto">
								<Table>
									<TableHeader>
										<TableRow>
											<TableHead className="w-[50px]">No</TableHead>
											<TableHead className="w-[90px]">Kode</TableHead>
											<TableHead>Uraian / Parameter Input</TableHead>
											<TableHead className="w-[80px]">Satuan</TableHead>
											<TableHead className="w-[180px]">Desember {year} (_Prev)</TableHead>
											<TableHead className="w-[180px]">Rekap Tahunan {year} (Acuan)</TableHead>
										</TableRow>
									</TableHeader>
									<TableBody>
										{inputList.length === 0 ? (
											<TableRow>
												<TableCell colSpan={6} className="text-center py-6 text-muted-foreground text-sm">
													Tidak ada master input yang tersedia.
												</TableCell>
											</TableRow>
										) : (
											inputList.map((item, index) => (
												<TableRow key={item.id}>
													<TableCell className="font-mono text-xs">{item.seq ?? index + 1}</TableCell>
													<TableCell className="font-mono font-medium text-xs">{item.kode}</TableCell>
													<TableCell>
														<div className="text-sm font-medium">{item.description}</div>
														{item.aspect && <div className="text-muted-foreground text-xs">{item.aspect.name}</div>}
													</TableCell>
													<TableCell className="text-xs text-muted-foreground">{item.satuan || "-"}</TableCell>
													<TableCell>
														<Input
															type="number"
															step="any"
															disabled={!canEdit || processing}
															value={data.desember_nilais[index] ?? 0}
															onChange={(e) => handleDesemberChange(index, e.target.value)}
															className="h-8 text-right font-mono text-xs"
														/>
													</TableCell>
													<TableCell>
														<Input
															type="number"
															step="any"
															disabled={!canEdit || processing}
															value={data.rekap_nilais[index] ?? 0}
															onChange={(e) => handleRekapChange(index, e.target.value)}
															className="h-8 text-right font-mono text-xs"
														/>
													</TableCell>
												</TableRow>
											))
										)}
									</TableBody>
								</Table>
							</div>

							{canEdit && (
								<div className="mt-6 flex justify-end gap-3">
									<Button type="submit" disabled={processing || inputList.length === 0}>
										<Save className="mr-2 h-4 w-4" />
										{processing ? "Menyimpan..." : "Simpan Setup Baseline"}
									</Button>
								</div>
							)}
						</CardContent>
					</Card>
				</form>
			</div>
		</AppLayout>
	);
}
