import { useForm } from "@inertiajs/react";
import { AlertCircle, Save } from "lucide-react";
import { useMemo } from "react";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";

export interface MasterInputItem {
	id: string;
	seq: number;
	kode: string;
	description: string;
	satuan: string;
	formula: string;
	aspect?: { name: string } | null;
	masterSource?: { name: string } | null;
}

interface BaselineTransaksiTabProps {
	year: number;
	inputs: { data: MasterInputItem[] } | MasterInputItem[];
	desemberNilais: Record<string, number>;
	rekapNilais: Record<string, number>;
	canEdit: boolean;
}

export default function BaselineTransaksiTab({
	year,
	inputs,
	desemberNilais,
	rekapNilais,
	canEdit,
}: BaselineTransaksiTabProps) {
	const inputList: MasterInputItem[] = useMemo(() => {
		if (Array.isArray(inputs)) {
			return inputs;
		}
		return inputs?.data ?? [];
	}, [inputs]);

	const { data, setData, post, processing } = useForm({
		year,
		master_input_ids: inputList.map((item) => item.id),
		desember_nilais: inputList.map((item) => (desemberNilais[item.id] !== undefined ? desemberNilais[item.id] : "")),
		rekap_nilais: inputList.map((item) => (rekapNilais[item.id] !== undefined ? rekapNilais[item.id] : "")),
	});

	const handleDesemberChange = (index: number, val: string) => {
		const updated = [...data.desember_nilais];
		updated[index] = val;
		setData("desember_nilais", updated);
	};

	const handleRekapChange = (index: number, val: string) => {
		const updated = [...data.rekap_nilais];
		updated[index] = val;
		setData("rekap_nilais", updated);
	};

	const handleSubmit = (e: React.FormEvent) => {
		e.preventDefault();
		post("/master/baseline", {
			preserveScroll: true,
		});
	};

	return (
		<div className="space-y-4">
			<div>
				<h3 className="text-lg font-medium">Transaksi Desember & Rekap Tahunan Penuh ({year})</h3>
				<p className="text-sm text-muted-foreground">
					Gunakan tab ini jika Anda memiliki data mentah per item input sepanjang tahun {year}. Jika Anda hanya memiliki
					angka capaian audit, cukup gunakan tab Baseline Laporan Akhir.
				</p>
			</div>

			{!canEdit && (
				<Alert variant="destructive">
					<AlertCircle className="h-4 w-4" />
					<AlertTitle>Perhatian</AlertTitle>
					<AlertDescription>
						Tahun {year + 1} sudah memiliki transaksi aktif. Setup baseline transaksi tidak dapat diubah agar tidak
						memicu inkonsistensi agregasi.
					</AlertDescription>
				</Alert>
			)}

			<form onSubmit={handleSubmit} className="space-y-4">
				<Card>
					<CardContent className="p-0">
						<Table>
							<TableHeader>
								<TableRow>
									<TableHead className="w-[50px] text-center">No</TableHead>
									<TableHead className="w-[100px]">Kode</TableHead>
									<TableHead>Deskripsi</TableHead>
									<TableHead className="w-[100px]">Satuan</TableHead>
									<TableHead className="w-[180px]">Aspek</TableHead>
									<TableHead className="w-[180px] text-center">Desember {year}</TableHead>
									<TableHead className="w-[180px] text-center">Rekap Tahunan {year}</TableHead>
								</TableRow>
							</TableHeader>
							<TableBody>
								{inputList.map((item, index) => (
									<TableRow key={item.id}>
										<TableCell className="text-center font-mono text-xs">{item.seq || index + 1}</TableCell>
										<TableCell className="font-mono text-xs font-semibold">{item.kode}</TableCell>
										<TableCell>
											<div className="font-medium text-sm">{item.description}</div>
											{item.masterSource?.name && (
												<div className="text-xs text-muted-foreground">{item.masterSource.name}</div>
											)}
										</TableCell>
										<TableCell className="text-sm font-mono">{item.satuan || "-"}</TableCell>
										<TableCell className="text-sm">{item.aspect?.name || "-"}</TableCell>
										<TableCell>
											<Input
												type="number"
												step="any"
												value={data.desember_nilais[index] ?? ""}
												onChange={(e) => handleDesemberChange(index, e.target.value)}
												disabled={!canEdit || processing}
												placeholder="Kosongkan jika N/A"
												className="text-right font-mono"
											/>
										</TableCell>
										<TableCell>
											<Input
												type="number"
												step="any"
												value={data.rekap_nilais[index] ?? ""}
												onChange={(e) => handleRekapChange(index, e.target.value)}
												disabled={!canEdit || processing}
												placeholder="Kosongkan jika N/A"
												className="text-right font-mono"
											/>
										</TableCell>
									</TableRow>
								))}
							</TableBody>
						</Table>
					</CardContent>
				</Card>

				{canEdit && (
					<div className="flex justify-end gap-2">
						<Button type="submit" disabled={processing}>
							<Save className="h-4 w-4 mr-2" />
							{processing ? "Menyimpan..." : "Simpan Transaksi & Rekap Baseline"}
						</Button>
					</div>
				)}
			</form>
		</div>
	);
}
